<?php

namespace App\Modules\Visa\Services;

use App\Models\User;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Visa applications: submission, the review workflow, documents and history.
 * The agency records the authority's decision; it never makes one.
 * Must run inside an agency context.
 */
class VisaApplicationService
{
    public const APPLICANT_FIELDS = [
        'first_name', 'last_name', 'gender', 'email', 'phone', 'home_address', 'occupation', 'employer', 'date_of_birth', 'place_of_birth',
        'marital_status', 'nationality', 'passport_number', 'passport_issuing_country', 'passport_issue_date', 'passport_expiry',
        'travel_date', 'return_date', 'purpose', 'accommodation', 'funding_source', 'sponsor_details', 'previous_refusal', 'refusal_details',
        'emergency_contact_name', 'emergency_contact_phone',
    ];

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
        $data = $this->normalise($data);
        $this->assertPassportValidity($service->passport_validity_months, $data['passport_expiry'], $data['travel_date'] ?? null, $data['return_date'] ?? null);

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
        $applicant = $this->normalise($applicant);
        if (array_intersect(['passport_expiry', 'travel_date', 'return_date'], array_keys($applicant)) !== []) {
            $merged = $applicant + [
                'passport_expiry' => $application->passport_expiry?->toDateString(),
                'travel_date' => $application->travel_date?->toDateString(),
                'return_date' => $application->return_date?->toDateString(),
            ];
            $months = $application->service_snapshot['passport_validity_months'] ?? null;
            $this->assertPassportValidity(is_numeric($months) ? (int) $months : null, $merged['passport_expiry'], $merged['travel_date'], $merged['return_date']);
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

        $this->assertStorage((int) $file->getSize(), $actorType);
        $disk = (string) config('platform.uploads.document_disk', 'local');
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs($this->folder($application), Str::uuid().'.'.$extension, ['disk' => $disk]);
        if ($path === false) {
            throw new ApiException('The document could not be stored. Try again.', 'upload_failed', 500);
        }

        return $this->record($application, [
            'requirement' => $requirement,
            'source' => 'upload',
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'disk' => $disk,
            'path' => $path,
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
            // Staff uploads (e.g. the issued visa) need no review.
            'status' => $actorType === 'staff' ? VisaApplicationDocument::ACCEPTED : VisaApplicationDocument::PENDING,
        ], $actor, $actorType);
    }

    /**
     * Copies the customer's passport photo or data page from their profile into
     * the application, for the requirement that asks for it. The copy is a file
     * of its own, so later changes to the profile do not alter what was sent,
     * and it is reviewed like any applicant document.
     *
     * @param  'customer'|'staff'  $actorType
     */
    public function addFromProfile(VisaApplication $application, string $type, User $actor, string $actorType): VisaApplicationDocument
    {
        if (! VisaStatus::isOpen($application->status)) {
            throw new ApiException('Documents can only be added while the application is open.', 'visa_application_closed', 422);
        }
        $profile = CustomerDocument::query()->where('customer_id', $application->customer_id)->where('type', $type)->first()
            ?? throw ApiException::notFound($actorType === 'customer'
                ? sprintf('There is no %s on your profile. Upload one on your profile page first.', strtolower(CustomerDocument::LABELS[$type]))
                : sprintf('The customer has no %s on file.', strtolower(CustomerDocument::LABELS[$type])));

        $requirement = collect($application->service_snapshot['requirements'] ?? [])
            ->first(fn (array $r) => VisaCatalog::requirementKind($r) === $type)['label'] ?? CustomerDocument::LABELS[$type];
        $provided = $application->documents()->where('requirement', $requirement)
            ->whereIn('status', [VisaApplicationDocument::PENDING, VisaApplicationDocument::ACCEPTED])->exists();
        if ($provided) {
            throw new ApiException(sprintf('"%s" already has a document. Remove it first to use the one from the profile.', $requirement), 'requirement_provided', 422);
        }
        if ($application->documents()->count() >= VisaCatalog::MAX_DOCUMENTS) {
            throw new ApiException('This application already has the maximum number of documents. Remove one first.', 'document_limit', 422);
        }
        $this->assertStorage((int) $profile->size, $actorType);

        $source = Storage::disk($profile->disk);
        if (! $source->exists($profile->path)) {
            throw ApiException::notFound('The profile file is missing. Upload it again on the profile page.');
        }
        $disk = (string) config('platform.uploads.document_disk', 'local');
        $extension = pathinfo($profile->path, PATHINFO_EXTENSION) ?: 'jpg';
        $path = $this->folder($application).'/'.Str::uuid().'.'.$extension;
        $stream = $source->readStream($profile->path);
        try {
            if (! Storage::disk($disk)->writeStream($path, $stream)) {
                throw new ApiException('The document could not be stored. Try again.', 'upload_failed', 500);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $this->record($application, [
            'requirement' => $requirement,
            'source' => 'profile',
            'original_name' => CustomerDocument::LABELS[$type].'.'.$extension,
            'disk' => $disk,
            'path' => $path,
            'mime_type' => $profile->mime_type,
            'size' => $profile->size,
            'status' => VisaApplicationDocument::PENDING,
        ], $actor, $actorType);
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
        return $application->load(['service', 'customer.documents', 'assignee', 'documents.uploader', 'documents.reviewer', 'history.actor', 'feeBooking']);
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

    /** @param 'customer'|'staff' $actorType */
    private function record(VisaApplication $application, array $attributes, User $actor, string $actorType): VisaApplicationDocument
    {
        try {
            return DB::transaction(function () use ($application, $attributes, $actor, $actorType) {
                $document = new VisaApplicationDocument;
                $document->forceFill($attributes + [
                    'visa_application_id' => $application->getKey(),
                    'uploaded_by_type' => $actorType,
                    'uploaded_by' => $actor->getKey(),
                ])->save();
                $this->audit->log('visa_document.uploaded', $application, [], [
                    'document_id' => $document->getKey(), 'requirement' => $attributes['requirement'], 'source' => $attributes['source'], 'actor' => $actorType,
                ]);

                return $document;
            });
        } catch (Throwable $e) {
            Storage::disk($attributes['disk'])->delete($attributes['path']);
            throw $e;
        }
    }

    /** @param 'customer'|'staff' $actorType */
    private function assertStorage(int $bytes, string $actorType): void
    {
        try {
            $this->subscriptions->assertStorageAvailable($this->context->require(), $bytes);
        } catch (ApiException $e) {
            // Customers are told what to do, not the agency's plan details.
            throw $actorType === 'customer' ? ApiException::forbidden('The agency cannot accept more files at the moment. Please contact them.', $e->errorCode) : $e;
        }
    }

    private function folder(VisaApplication $application): string
    {
        return sprintf('agencies/%d/visa/%d', $application->agency_id, $application->getKey());
    }

    /** Upper-cases codes, compacts the passport number, and drops details that no longer apply. */
    private function normalise(array $data): array
    {
        foreach (['nationality', 'passport_issuing_country'] as $code) {
            if (isset($data[$code])) {
                $data[$code] = strtoupper($data[$code]);
            }
        }
        if (isset($data['passport_number'])) {
            $data['passport_number'] = strtoupper(preg_replace('/\s+/', '', $data['passport_number']));
        }
        if (array_key_exists('funding_source', $data) && $data['funding_source'] !== 'sponsor') {
            $data['sponsor_details'] = null;
        }
        if (array_key_exists('previous_refusal', $data)) {
            $data['previous_refusal'] = (bool) $data['previous_refusal'];
            if (! $data['previous_refusal']) {
                $data['refusal_details'] = null;
            }
        }

        return $data;
    }

    /**
     * Many authorities require the passport to stay valid for some months
     * after the trip. The agency sets the number per service; null means
     * only that the passport has not expired (checked by the validation rules).
     */
    private function assertPassportValidity(?int $months, mixed $expiry, mixed $travel, mixed $return): void
    {
        if (! $months || ! $expiry) {
            return;
        }
        $from = Carbon::parse($return ?: ($travel ?: now()->toDateString()));
        $needed = $from->copy()->addMonthsNoOverflow($months);
        if (Carbon::parse($expiry)->lt($needed)) {
            throw ValidationException::withMessages(['passport_expiry' => sprintf(
                'For this visa the passport must be valid for at least %d %s after the %s, that is until %s or later. Renew the passport before applying.',
                $months, $months === 1 ? 'month' : 'months', $return ? 'return date' : ($travel ? 'travel date' : 'application'), $needed->format('j M Y'),
            )]);
        }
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
