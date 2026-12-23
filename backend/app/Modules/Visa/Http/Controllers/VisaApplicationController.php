<?php

namespace App\Modules\Visa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Http\Requests\VisaApplicantRules;
use App\Modules\Visa\Http\Resources\VisaApplicationResource;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Services\VisaApplicationService;
use App\Modules\Visa\Services\VisaFeeService;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use App\Support\Http\ApiException;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff review of visa applications. Document downloads and full passport
 * numbers additionally need customers.view_sensitive.
 */
class VisaApplicationController extends Controller
{
    public function __construct(
        private readonly VisaApplicationService $applications,
        private readonly AccessControl $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = VisaApplication::query()->with(['assignee', 'customer'])->withCount('documents');
        foreach (['status', 'destination_country', 'visa_category', 'customer_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }
        if ($assigned = $request->query('assigned_to')) {
            $assigned === 'me' ? $query->where('assigned_to', $request->user()->getKey())
                : ($assigned === 'none' ? $query->whereNull('assigned_to') : $query->where('assigned_to', (int) $assigned));
        }
        if ($request->query('open') === '1') {
            $query->whereIn('status', VisaStatus::OPEN);
        }
        $sensitive = $this->sensitive($request);

        return VisaApplicationResource::collection(ListQuery::paginate($query, $request,
            searchable: ['reference', 'first_name', 'last_name', 'email'],
            sortable: ['created_at', 'updated_at', 'submitted_at', 'travel_date', 'status'],
            defaultSort: '-updated_at',
        )->through(fn (VisaApplication $a) => (new VisaApplicationResource($a))->for('staff', $sensitive)));
    }

    public function show(Request $request, VisaApplication $application): VisaApplicationResource
    {
        return $this->present($request, $this->applications->load($application));
    }

    public function store(Request $request): JsonResponse
    {
        $agencyId = $this->context->id();
        $data = $request->validate(VisaApplicantRules::rules() + [
            'visa_service_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'assigned_to' => $this->assigneeRule($agencyId),
            'internal_notes' => ['nullable', 'string', 'max:10000'],
        ], VisaApplicantRules::messages());
        $service = VisaService::query()->find($data['visa_service_id'])
            ?? throw ValidationException::withMessages(['visa_service_id' => 'Choose one of this agency\'s visa services.']);
        $customer = Customer::query()->find($data['customer_id'])
            ?? throw ValidationException::withMessages(['customer_id' => 'Choose one of this agency\'s customers.']);

        $application = $this->applications->submit($service, $customer, $data, $request->user(), 'staff');

        return $this->present($request, $application)->response()->setStatusCode(201);
    }

    public function update(Request $request, VisaApplication $application): VisaApplicationResource
    {
        $data = $request->validate(VisaApplicantRules::rules(partial: true) + [
            'assigned_to' => $this->assigneeRule($this->context->id()),
            'internal_notes' => ['nullable', 'string', 'max:10000'],
        ], VisaApplicantRules::messages());
        if (array_key_exists('passport_number', $data) && ! $this->sensitive($request)) {
            throw ApiException::forbidden('You need permission to view sensitive customer data to change passport numbers.', 'permission_denied');
        }

        return $this->present($request, $this->applications->update($application, $data));
    }

    public function status(Request $request, VisaApplication $application): VisaApplicationResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(VisaStatus::LABELS))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->present($request, $this->applications->transition($application, $data['status'], $data['note'] ?? null, $request->user()));
    }

    public function uploadDocument(Request $request, VisaApplication $application): VisaApplicationResource
    {
        $data = $request->validate(self::documentRules());
        $this->applications->addDocument($application, $data['file'], $data['requirement'] ?? null, $request->user(), 'staff');

        return $this->present($request, $this->applications->load($application));
    }

    /** Copies the customer's passport photo or data page from their profile. Needs customers.view_sensitive (route). */
    public function documentFromProfile(Request $request, VisaApplication $application): VisaApplicationResource
    {
        $data = $request->validate(['type' => ['required', Rule::in(CustomerDocument::TYPES)]]);
        $this->applications->addFromProfile($application, $data['type'], $request->user(), 'staff');

        return $this->present($request, $this->applications->load($application));
    }

    public function reviewDocument(Request $request, VisaApplication $application, int $document): VisaApplicationResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([VisaApplicationDocument::ACCEPTED, VisaApplicationDocument::REJECTED, VisaApplicationDocument::PENDING])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->applications->reviewDocument($this->document($application, $document), $data['status'], $data['note'] ?? null, $request->user());

        return $this->present($request, $this->applications->load($application));
    }

    public function downloadDocument(Request $request, VisaApplication $application, int $document): StreamedResponse
    {
        if (! $this->sensitive($request)) {
            throw ApiException::forbidden('You need permission to view sensitive customer data to open applicant documents.', 'permission_denied');
        }

        return $this->applications->download($this->document($application, $document));
    }

    /** Shared by the customer controller. */
    public static function documentRules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('platform.uploads.document_max_kb'), 'mimes:'.implode(',', VisaCatalog::DOCUMENT_MIMES)],
            'requirement' => ['nullable', 'string', 'max:200'],
        ];
    }

    private function document(VisaApplication $application, int $id): VisaApplicationDocument
    {
        return $application->documents()->whereKey($id)->first() ?? throw ApiException::notFound('Document not found.');
    }

    private function assigneeRule(?int $agencyId): array
    {
        return ['nullable', 'integer', Rule::exists('agency_user', 'user_id')->where('agency_id', $agencyId)->where('status', 'active')];
    }

    /** Creates the fee booking and sends the customer a quotation to accept and pay online. */
    public function requestFees(Request $request, VisaApplication $application, VisaFeeService $fees): VisaApplicationResource
    {
        if (! $this->access->agencyCan($request->user(), $this->context->require(), 'quotations.manage')) {
            throw ApiException::forbidden('Requesting fees sends a quotation: you need permission to manage quotations.', 'permission_denied');
        }
        $data = $request->validate([
            'service_fee' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'government_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $fees->request($application, $data, $request->user());

        return $this->present($request, $this->applications->load($application->refresh()));
    }

    private function sensitive(Request $request): bool
    {
        return $this->access->agencyCan($request->user(), $this->context->require(), 'customers.view_sensitive');
    }

    private function present(Request $request, VisaApplication $application): VisaApplicationResource
    {
        return (new VisaApplicationResource($application))->for('staff', $this->sensitive($request));
    }
}
