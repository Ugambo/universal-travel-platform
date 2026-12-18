<?php

namespace App\Modules\Enquiries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Enquiries\Models\ContactEnquiry;
use App\Modules\Enquiries\Services\EnquiryService;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public function __construct(private readonly EnquiryService $enquiries, private readonly TenantContext $context) {}

    /** Public website contact form. */
    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'service_key' => ['nullable', 'string', Rule::in(ServiceCatalog::keys())],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'travel_date' => ['nullable', 'date', 'after_or_equal:today'],
            'travellers' => ['nullable', 'integer', 'min:1', 'max:500'],
            'website' => ['nullable', 'max:0'], // honeypot: must stay empty
        ]);
        unset($data['website']);

        $enquiry = $this->enquiries->submit($this->context->require(), $data, $request->ip());

        return response()->json(['message' => 'Thank you. Your enquiry has been received and the team will contact you shortly.', 'data' => ['reference' => $enquiry->reference]], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = ContactEnquiry::query()->with('assignee:id,name');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        $page = ListQuery::paginate($query, $request, ['name', 'email', 'reference', 'subject'], ['created_at', 'status', 'name']);

        return response()->json([
            'data' => collect($page->items())->map(fn (ContactEnquiry $e) => $this->present($e)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'counts' => ContactEnquiry::query()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')],
        ]);
    }

    public function update(Request $request, ContactEnquiry $enquiry): JsonResponse
    {
        $agencyId = $this->context->require()->getKey();
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(ContactEnquiry::STATUSES)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('agency_user', 'user_id')->where('agency_id', $agencyId)->where('status', AgencyMembership::STATUS_ACTIVE)],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        return response()->json(['data' => $this->present($this->enquiries->update($enquiry, $data)->load('assignee:id,name'))]);
    }

    private function present(ContactEnquiry $e): array
    {
        return [
            'id' => $e->id, 'reference' => $e->reference, 'name' => $e->name, 'email' => $e->email, 'phone' => $e->phone,
            'service_key' => $e->service_key, 'subject' => $e->subject, 'message' => $e->message,
            'travel_date' => $e->travel_date?->toDateString(), 'travellers' => $e->travellers, 'status' => $e->status,
            'assignee' => $e->assignee?->only(['id', 'name']), 'internal_notes' => $e->internal_notes,
            'created_at' => $e->created_at?->toIso8601String(),
        ];
    }
}
