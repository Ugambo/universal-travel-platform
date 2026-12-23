<?php

namespace App\Modules\Customers\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use App\Support\Images\ImageSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * A customer's passport photo and passport data page.
 *
 * Pictures are decoded, turned upright and redrawn as JPEGs (no camera or GPS metadata survives,
 * nor anything disguised as an image). The data page may also be a PDF, which is checked to be
 * one and kept as sent. Files sit on the private document disk under the agency's folder, count
 * towards the agency's storage, and are replaced in place: a customer has at most one of each.
 */
class CustomerDocumentService
{
    /** Longest side kept, in pixels: enough for a print-quality photo and a legible scan. */
    private const MAX_SIDE = [CustomerDocument::PASSPORT_PHOTO => 1200, CustomerDocument::PASSPORT_DATA_PAGE => 2400];

    /** Below this the picture is too small to be of use: the photo's shorter side, the scan's longer side. */
    private const MIN_SIDE = [CustomerDocument::PASSPORT_PHOTO => 300, CustomerDocument::PASSPORT_DATA_PAGE => 800];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SubscriptionService $subscriptions,
        private readonly TenantContext $context,
    ) {}

    /** @param 'customer'|'staff' $actorType */
    public function store(Customer $customer, string $type, UploadedFile $file, User $actor, string $actorType): CustomerDocument
    {
        [$bytes, $mime, $extension, $width, $height] = $this->prepare($type, $file);

        try {
            $this->subscriptions->assertStorageAvailable($this->context->require(), strlen($bytes));
        } catch (ApiException $e) {
            // Customers are told what to do, not the agency's plan details.
            throw $actorType === 'customer' ? ApiException::forbidden('The agency cannot accept more files at the moment. Please contact them.', $e->errorCode) : $e;
        }

        $disk = (string) config('platform.uploads.document_disk', 'local');
        $path = sprintf('agencies/%d/customers/%d/%s.%s', $customer->agency_id, $customer->getKey(), Str::uuid(), $extension);
        if (! Storage::disk($disk)->put($path, $bytes)) {
            throw new ApiException('The file could not be stored. Try again.', 'upload_failed', 500);
        }

        try {
            [$document, $old] = DB::transaction(function () use ($customer, $type, $actor, $actorType, $disk, $path, $mime, $bytes, $width, $height) {
                $old = CustomerDocument::query()->where('customer_id', $customer->getKey())->where('type', $type)->lockForUpdate()->first();
                $previous = $old ? ['disk' => $old->disk, 'path' => $old->path] : null;
                $document = $old ?? new CustomerDocument;
                $document->forceFill([
                    'customer_id' => $customer->getKey(),
                    'type' => $type,
                    'disk' => $disk,
                    'path' => $path,
                    'mime_type' => $mime,
                    'size' => strlen($bytes),
                    'width' => $width,
                    'height' => $height,
                    'uploaded_by_type' => $actorType,
                    'uploaded_by' => $actor->getKey(),
                ])->save();
                $this->audit->log($previous ? 'customer.document_replaced' : 'customer.document_uploaded', $customer, [], [
                    'document' => $type, 'actor' => $actorType, 'size' => strlen($bytes), 'mime_type' => $mime,
                ]);

                return [$document, $previous];
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
        if ($old) {
            Storage::disk($old['disk'])->delete($old['path']);
        }

        return $document;
    }

    /** @param 'customer'|'staff' $actorType */
    public function remove(Customer $customer, string $type, string $actorType): void
    {
        $document = $this->find($customer, $type);
        DB::transaction(function () use ($customer, $document, $type, $actorType) {
            $document->delete();
            $this->audit->log('customer.document_removed', $customer, ['document' => $type], ['actor' => $actorType]);
        });
        Storage::disk($document->disk)->delete($document->path);
    }

    /** Removes every document of a customer, files included (used when the customer record is deleted). */
    public function removeAll(Customer $customer): void
    {
        $documents = $customer->documents()->get();
        if ($documents->isEmpty()) {
            return;
        }
        CustomerDocument::query()->whereKey($documents->modelKeys())->delete();
        foreach ($documents as $document) {
            Storage::disk($document->disk)->delete($document->path);
        }
    }

    public function find(Customer $customer, string $type): CustomerDocument
    {
        $document = CustomerDocument::query()->where('customer_id', $customer->getKey())->where('type', $type)->first();
        if (! $document) {
            throw ApiException::notFound('No '.strtolower(CustomerDocument::LABELS[$type] ?? 'document').' has been uploaded.');
        }

        return $document;
    }

    public function response(Customer $customer, CustomerDocument $document, bool $download = false): StreamedResponse
    {
        $storage = Storage::disk($document->disk);
        if (! $storage->exists($document->path)) {
            throw ApiException::notFound('The file is missing.');
        }
        $name = Str::slug(CustomerDocument::LABELS[$document->type]).'-'.$customer->reference.'.'.pathinfo($document->path, PATHINFO_EXTENSION);

        return $storage->response($document->path, $name, [
            'Content-Type' => $document->mime_type,
            // Identity documents: never kept by shared caches or left in the browser cache.
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ], $download ? 'attachment' : 'inline');
    }

    /** @return array{0: string, 1: string, 2: string, 3: ?int, 4: ?int} bytes, mime type, extension, width, height */
    private function prepare(string $type, UploadedFile $file): array
    {
        $path = (string) $file->getRealPath();
        if ($type === CustomerDocument::PASSPORT_DATA_PAGE && strtolower((string) $file->getClientOriginalExtension()) === 'pdf') {
            $head = (string) file_get_contents($path, false, null, 0, 1024);
            if (! str_contains($head, '%PDF-')) {
                throw new ApiException('This file is not a readable PDF. Upload a PDF, JPG or PNG.', 'invalid_document');
            }

            return [(string) file_get_contents($path), 'application/pdf', 'pdf', null, null];
        }

        $image = ImageSanitizer::decode($path);
        $measured = $type === CustomerDocument::PASSPORT_PHOTO ? min(imagesx($image), imagesy($image)) : max(imagesx($image), imagesy($image));
        if ($measured < self::MIN_SIDE[$type]) {
            throw new ApiException($type === CustomerDocument::PASSPORT_PHOTO
                ? 'This photo is too small. Use a photo at least 300 pixels wide.'
                : 'This scan is too small to read. Scan or photograph the page at a higher resolution.', 'image_too_small');
        }
        $image = ImageSanitizer::fit($image, self::MAX_SIDE[$type]);

        return [ImageSanitizer::jpeg($image, 88), 'image/jpeg', 'jpg', imagesx($image), imagesy($image)];
    }
}
