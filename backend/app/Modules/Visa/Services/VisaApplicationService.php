<?php

namespace App\Modules\Visa\Services;

use App\Models\User;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use App\Support\Http\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Visa applications: submission, the review workflow, documents and history.
 * The agency records the authority's decision; it never makes one.
 * Must run inside an agency context.
 */
class VisaApplicationService
{
    public const APPLICANT_FIELDS = ['first_name', 'last_name', 'email', 'phone', 'date_of_birth', 'nationality', 'passport_number', 'passport_expiry', 'travel_date', 'return_date', 'purpose'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyServiceManager $services,
        private readonly VisaNotifier $notifier,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** @param 'customer'|'staff' $actorType */
    public function submit(VisaService $service, Customer $customer, array $data, User $actor, string $actorType): VisaApplication
    {
        $agency = $this->context->require();
        if (! $this->services->isEnabled($agency, 'visa_assistance')) {
            throw new ApiException('This agency is not offering visa assistance at the moment.', 'service_not_enabled', 422, ['service_key' => 'visa_assistance']);
        }
        if ($actorType === 'customer' && $service->status !== VisaService::STATUS_PUBLISHED) {
            throw ApiException::notFound('Visa service not found.');
        }
        if ($service->status === VisaService::STATUS_ARCHIVED) {
            throw new ApiException('This visa service is archived and no longer accepts applications.', 'visa_service_archived', 422);
        }

        $application = DB::transaction(function () use ($service, $customer, $data, $actor, $actorType) {
            $application = new VisaApplication(Arr::only($data, [...self::APPLICANT_FIELDS, ...($actorType === 'staff' ? ['assigned_to', 'internal_notes'] : [])]));
            $application->forceFill([
                'reference' => $this->nextReference(),
                'visa_service_id' => $service->getKey(),
                'customer_id' => $customer->getKey(),
                'user_id' => $actorType === 'customer' ? $actor->getKey() : null,
                'service_snapshot' => $service->snapshot(),
                'destination_country' => $service->country_code,
                'visa_category' => $service->visa_category,
                'nationality' => strtoupper($data['nationality']),
                'passport_number' => strtoupper(preg_replace('/\s+/', '', $data['passport_number'])),
                'email' => Str::lower($data['email']),
                'status' => VisaStatus::SUBMITTED,
                'submitted_at' => now(),
            ])->save();
            $this->history($application, null, VisaStatus::SUBMITTED, $actorType, $actor, $actorType === 'staff' ? 'Created by the agency.' : null);
            $this->audit->log('visa_application.submitted', $application, [], [
                'reference' => $application->reference, 'service' => $service->name, 'actor' => $actorType,
            ]);

            return $application;
        });

        $this->notifier->submitted($agency, $application);

        return $this->load($application);
    }

    /** Staff edits: applicant details while the application is open, assignment and notes at any time. */
    public function update(VisaApplication $application, array $data): VisaApplication
    {
        $applicant = Arr::only($data, self::APPLICANT_FIELDS);
        if ($applicant !== [] && ! VisaStatus::isOpen($application->status)) {
            throw new ApiException('Applicant details can only change while the application is open.', 'visa_application_closed', 422);
        }
        if (isset($applicant['passport_number'])) {
            $applicant['passport_number'] = strtoupper(preg_replace('/\s+/', '', $applicant['passport_number']));
        }
        if (isset($applicant['nationality'])) {
            $applicant['nationality'] = strtoupper($applicant['nationality']);
        }

        return DB::transaction(function () use ($application, $applicant, $data) {
            $application->fill($applicant + Arr::only($data, ['assigned_to', 'internal_notes']))->save();
            $this->audit->logChanges('visa_application.updated', $application);

            return $this->load($application);
        });
    }

    /** A staff status change, validated against the workflow. */
    public function transition(VisaApplication $application, string $to, ?string $note, User $actor): VisaApplication
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        if (! array_key_exists($to, VisaStatus::LABELS)) {
            throw new ApiException('Unknown status.', 'invalid_status', 422);
        }
        if (in_array($to, VisaStatus::NOTE_REQUIRED, true) && $note === null) {
            throw new ApiException('Add a note the applicant can read explaining this change.', 'note_required', 422, ['field' => 'note']);
        }

        $application = DB::transaction(function () use ($application, $to, $note, $actor) {
            $locked = VisaApplication::query()->whereKey($application->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! VisaStatus::canTransition($from, $to)) {
                throw new ApiException(sprintf('An application that is "%s" cannot move to "%s".', VisaStatus::LABELS[$from], VisaStatus::LABELS[$to]), 'invalid_transition', 422, ['from' => $from, 'to' => $to]);
            }
            $this->applyStatus($locked, $to);
            $this->history($locked, $from, $to, 'staff', $actor, $note);
            $this->audit->log('visa_application.status_changed', $locked, ['status' => $from], ['status' => $to], ['note' => $note]);

            return $locked;
        });

        $this->notifier->statusChanged($this->context->require(), $application, $to, $note);

        return $this->load($application);
    }

    /** The applicant sends the application back after adding documents. */
    public function resubmit(VisaApplication $application, User $actor, ?string $note): VisaApplication
    {
        return $this->customerMove($application, $actor, VisaStatus::UNDER_REVIEW, [VisaStatus::DOCUMENTS_REQUIRED], $note,
            'resubmitted', 'sent documents back for review', 'Only an application waiting for documents can be sent back for review.');
    }

    public function withdraw(VisaApplication $application, User $actor, ?string $note): VisaApplication
    {
        return $this->customerMove($application, $actor, VisaStatus::CANCELLED, VisaStatus::CUSTOMER_CANCELLABLE, $note ?: 'Withdrawn by the applicant.',
            'withdrawn', 'withdrew the application', 'This application can no longer be withdrawn online. Contact the agency.');
    }

    /** @param 'customer'|'staff' $actorType */
    public function addDocument(VisaApplication $application, UploadedFile $file, ?string $requirement, User $actor, string $actorType): VisaApplicationDocument
    {
        if (! VisaStatus::isOpen($application->status)) {
            throw new ApiException('Documents can only be added while the application is open.', 'visa_application_closed', 422);
        }
        if ($application->documents()->count() >= VisaCatalog::MAX_DOCUMENTS) {
            throw new ApiException('This application already has the maximum number of documents. Remove one first.', 'document_limit', 422);
        }

        try {
            $this->subscriptions->assertStorageAvailable($this->context->require(), (int) $file->getSize());
        } catch (ApiException $e) {
            // Customers are told what to do, not the agency's plan details.
            throw $actorType === 'customer' ? ApiException::forbidden('The agency cannot accept more files at the moment. Please contact them.', $e->errorCode) : $e;
        }
        $disk = (string) config('platform.uploads.document_disk', 'local');
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs(
            sprintf('agencies/%d/visa/%d', $application->agency_id, $application->getKey()),
            Str::uuid().'.'.$extension,
            ['disk' => $disk],
        );
        if ($path === false) {
            throw new ApiException('The document could not be stored. Try again.', 'upload_failed', 500);
        }

        try {
            return DB::transaction(function () use ($application, $file, $requirement, $actor, $actorType, $disk, $path) {
                $document = new VisaApplicationDocument;
                $document->forceFill([
                    'visa_application_id' => $application->getKey(),
                    'requirement' => $requirement,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                    'disk' => $disk,
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size' => $file->getSize(),
                    'uploaded_by_type' => $actorType,
                    'uploaded_by' => $actor->getKey(),
                    // Staff uploads (e.g. the issued visa) need no review.
                    'status' => $actorType === 'staff' ? VisaApplicationDocument::ACCEPTED : VisaApplicationDocument::PENDING,
                ])->save();
                $this->audit->log('visa_document.uploaded', $application, [], [
                    'document_id' => $document->getKey(), 'requirement' => $requirement, 'actor' => $actorType,
                ]);

                return $document;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
    }

    public function reviewDocument(VisaApplicationDocument $document, string $status, ?string $note, User $actor): VisaApplicationDocument
    {
        if ($status === VisaApplicationDocument::REJECTED && ($note === null || trim($note) === '')) {
            throw new ApiException('Tell the applicant why the document was not accepted.', 'note_required', 422, ['field' => 'note']);
        }
        $document->forceFill([
            'status' => $status,
            'review_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'reviewed_by' => $actor->getKey(),
            'reviewed_at' => now(),
        ])->save();
        $this->audit->log('visa_document.reviewed', $document->application, [], ['document_id' => $document->getKey(), 'status' => $status]);

        return $document;
    }

    /** The applicant removes a document of their own that is still awaiting review. */
    public function removeDocument(VisaApplicationDocument $document, VisaApplication $application): void
    {
        if (! VisaStatus::isOpen($application->status)) {
            throw new ApiException('Documents can only be removed while the application is open.', 'visa_application_closed', 422);
        }
        if ($document->uploaded_by_type !== 'customer' || $document->status !== VisaApplicationDocument::PENDING) {
            throw ApiException::forbidden('Only your own documents that have not been reviewed yet can be removed.', 'document_locked');
        }
        DB::transaction(function () use ($document, $application) {
            $document->delete();
            $this->audit->log('visa_document.removed', $application, ['document_id' => $document->getKey()]);
        });
        Storage::disk($document->disk)->delete($document->path);
    }

    public function download(VisaApplicationDocument $document): StreamedResponse
    {
        $storage = Storage::disk($document->disk);
        if (! $storage->exists($document->path)) {
            throw ApiException::notFound('The document file is missing.');
        }

        return $storage->download($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function load(VisaApplication $application): VisaApplication
    {
        return $application->load(['service', 'customer', 'assignee', 'documents.uploader', 'documents.reviewer', 'history.actor', 'feeBooking']);
    }

    private function customerMove(VisaApplication $application, User $actor, string $to, array $from, ?string $note, string $event, string $summary, string $refusal): VisaApplication
    {
        $application = DB::transaction(function () use ($application, $actor, $to, $from, $note, $refusal) {
            $locked = VisaApplication::query()->whereKey($application->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw new ApiException($refusal, 'invalid_transition', 422, ['from' => $locked->status, 'to' => $to]);
            }
            $previous = $locked->status;
            $this->applyStatus($locked, $to);
            $this->history($locked, $previous, $to, 'customer', $actor, $note);
            $this->audit->log('visa_application.status_changed', $locked, ['status' => $previous], ['status' => $to], ['actor' => 'customer']);

            return $locked;
        });
        $this->notifier->applicantAction($this->context->require(), $application, $event, $summary);

        return $this->load($application);
    }

    private function applyStatus(VisaApplication $application, string $to): void
    {
        $application->forceFill(array_filter([
            'status' => $to,
            'decided_at' => in_array($to, VisaStatus::DECISIONS, true) ? now() : null,
            'completed_at' => $to === VisaStatus::COMPLETED ? now() : null,
            'cancelled_at' => $to === VisaStatus::CANCELLED ? now() : null,
        ]))->save();
    }

    private function history(VisaApplication $application, ?string $from, string $to, string $actorType, ?User $actor, ?string $note): void
    {
        $application->history()->create([
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'changed_by' => $actor?->getKey(),
            'note' => $note !== null ? Str::limit($note, 1990, '') : null,
        ]);
    }

    private function nextReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = 'VA-'.now()->format('ym').'-'.$suffix;
        } while (VisaApplication::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
