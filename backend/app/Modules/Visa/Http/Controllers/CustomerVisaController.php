<?php

namespace App\Modules\Visa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Visa\Http\Requests\VisaApplicantRules;
use App\Modules\Visa\Http\Resources\VisaApplicationResource;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Services\VisaApplicationService;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in customer's own visa applications. Requires a verified e-mail
 * address; every lookup is constrained to the customer's own CRM record, so
 * another customer's reference is a 404.
 */
class CustomerVisaController extends Controller
{
    public function __construct(private readonly VisaApplicationService $applications) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $page = VisaApplication::query()->where('customer_id', $this->customer($request)->getKey())
            ->withCount('documents')->latest()->latest('id')->paginate(20);

        return VisaApplicationResource::collection($page->through(fn (VisaApplication $a) => (new VisaApplicationResource($a))->for('customer', true)));
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $data = $request->validate(VisaApplicantRules::rules() + [
            'visa_service' => ['required', 'string', 'max:150'],
        ], VisaApplicantRules::messages());
        $service = VisaService::query()->published()->where('slug', $data['visa_service'])->first()
            ?? throw ApiException::notFound('Visa service not found.');

        $application = $this->applications->submit($service, $customer, $data, $request->user(), 'customer');

        return $this->present($application)->response()->setStatusCode(201);
    }

    public function show(Request $request, string $reference): VisaApplicationResource
    {
        return $this->present($this->applications->load($this->find($request, $reference)));
    }

    public function uploadDocument(Request $request, string $reference): VisaApplicationResource
    {
        $application = $this->find($request, $reference);
        $data = $request->validate(VisaApplicationController::documentRules());
        $this->applications->addDocument($application, $data['file'], $data['requirement'] ?? null, $request->user(), 'customer');

        return $this->present($this->applications->load($application));
    }

    public function documentFromProfile(Request $request, string $reference): VisaApplicationResource
    {
        $application = $this->find($request, $reference);
        $data = $request->validate(['type' => ['required', Rule::in(CustomerDocument::TYPES)]]);
        $this->applications->addFromProfile($application, $data['type'], $request->user(), 'customer');

        return $this->present($this->applications->load($application));
    }

    public function removeDocument(Request $request, string $reference, int $document): VisaApplicationResource
    {
        $application = $this->find($request, $reference);
        $this->applications->removeDocument($this->document($application, $document), $application);

        return $this->present($this->applications->load($application));
    }

    public function downloadDocument(Request $request, string $reference, int $document): StreamedResponse
    {
        return $this->applications->download($this->document($this->find($request, $reference), $document));
    }

    public function resubmit(Request $request, string $reference): VisaApplicationResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->present($this->applications->resubmit($this->find($request, $reference), $request->user(), $data['note'] ?? null));
    }

    public function withdraw(Request $request, string $reference): VisaApplicationResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->present($this->applications->withdraw($this->find($request, $reference), $request->user(), $data['note'] ?? null));
    }

    private function customer(Request $request): Customer
    {
        $user = $request->user();
        if ($user->email_verified_at === null) {
            throw ApiException::forbidden('Confirm your e-mail address to use visa assistance.', 'email_verification_required');
        }

        return Customer::query()->where('user_id', $user->getKey())->first()
            ?? throw ApiException::notFound('Customer profile not found.');
    }

    private function find(Request $request, string $reference): VisaApplication
    {
        return VisaApplication::query()->where('customer_id', $this->customer($request)->getKey())->where('reference', $reference)->first()
            ?? throw ApiException::notFound('Visa application not found.');
    }

    private function document(VisaApplication $application, int $id): VisaApplicationDocument
    {
        return $application->documents()->whereKey($id)->first() ?? throw ApiException::notFound('Document not found.');
    }

    private function present(VisaApplication $application): VisaApplicationResource
    {
        return (new VisaApplicationResource($application))->for('customer', true);
    }
}
