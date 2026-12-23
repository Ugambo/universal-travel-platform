<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Http\Resources\CustomerResource;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Customers\Services\CustomerDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Passport photo and passport data page. The customer manages their own; agency staff need
 * customers.view_sensitive to open them, and customers.manage as well to upload or remove
 * (for example for a customer who brings their passport to the office).
 */
class CustomerDocumentController extends Controller
{
    public function __construct(
        private readonly CustomerDocumentService $documents,
        private readonly CustomerPortalController $portal,
    ) {}

    public function ownStore(Request $request, string $type): CustomerResource
    {
        $customer = $this->portal->own($request);
        $this->documents->store($customer, $type, $this->validFile($request, $type), $request->user(), 'customer');

        return (new CustomerResource($customer->load('documents')))->withSensitive();
    }

    public function ownShow(Request $request, string $type): StreamedResponse
    {
        $customer = $this->portal->own($request);

        return $this->documents->response($customer, $this->documents->find($customer, $type), $request->boolean('download'));
    }

    public function ownDestroy(Request $request, string $type): CustomerResource
    {
        $customer = $this->portal->own($request);
        $this->documents->remove($customer, $type, 'customer');

        return (new CustomerResource($customer->load('documents')))->withSensitive();
    }

    public function show(Request $request, Customer $customer, string $type): StreamedResponse
    {
        return $this->documents->response($customer, $this->documents->find($customer, $type), $request->boolean('download'));
    }

    public function store(Request $request, Customer $customer, string $type): JsonResponse
    {
        $this->documents->store($customer, $type, $this->validFile($request, $type), $request->user(), 'staff');

        return (new CustomerResource($customer->load(['documents', 'user:id,avatar_path'])))->withSensitive()->response();
    }

    public function destroy(Customer $customer, string $type): JsonResponse
    {
        $this->documents->remove($customer, $type, 'staff');

        return (new CustomerResource($customer->load(['documents', 'user:id,avatar_path'])))->withSensitive()->response();
    }

    private function validFile(Request $request, string $type): UploadedFile
    {
        $mimes = $type === CustomerDocument::PASSPORT_DATA_PAGE ? 'jpg,jpeg,png,webp,pdf' : 'jpg,jpeg,png,webp';
        $request->validate(
            ['file' => ['required', 'file', 'max:'.(int) config('platform.uploads.document_max_kb'), 'mimes:'.$mimes]],
            ['file.mimes' => $type === CustomerDocument::PASSPORT_DATA_PAGE ? 'Upload a JPG, PNG, WebP or PDF file.' : 'Upload a JPG, PNG or WebP photo.'],
        );

        return $request->file('file');
    }
}
