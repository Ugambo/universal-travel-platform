<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Http\Requests\StaffBookingRequest;
use App\Modules\Bookings\Http\Requests\TravellersRequest;
use App\Modules\Bookings\Http\Resources\BookingResource;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Agency administration of bookings. {booking} binds by reference within the agency scope. */
class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly AccessControl $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(BookingStatus::all())],
            'service_key' => ['nullable', 'string', 'max:50'],
            'assigned_to' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $query = Booking::query()->with(['customer', 'assignee']);
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }
        if ($service = $filters['service_key'] ?? null) {
            $query->where('service_key', $service);
        }
        if (($assigned = $filters['assigned_to'] ?? null) !== null) {
            $assigned === 'me' ? $query->where('assigned_to', $request->user()->getKey())
                : ($assigned === 'none' ? $query->whereNull('assigned_to') : $query->where('assigned_to', (int) $assigned));
        }
        if ($from = $filters['from'] ?? null) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $filters['to'] ?? null) {
            $query->whereDate('created_at', '<=', $to);
        }

        return BookingResource::collection(ListQuery::paginate($query, $request,
            searchable: ['reference', 'contact_name', 'contact_email', 'contact_phone', 'destination_text', 'package_title'],
            sortable: ['created_at', 'travel_date', 'reference', 'total', 'updated_at'],
        ))->additional(['meta' => ['statuses' => BookingStatus::LABELS]]);
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        return $this->present($request, $booking);
    }

    public function store(StaffBookingRequest $request): JsonResponse
    {
        $booking = $this->bookings->createByStaff($request->validated(), $request->user());

        return $this->present($request, $booking)->response()->setStatusCode(201);
    }

    public function update(StaffBookingRequest $request, Booking $booking): BookingResource
    {
        return $this->present($request, $this->bookings->update($booking, $request->validated()));
    }

    public function transition(Request $request, Booking $booking): BookingResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(BookingStatus::all())],
            'note' => [Rule::requiredIf(in_array($request->input('status'), BookingStatus::NOTE_REQUIRED, true)), 'nullable', 'string', 'max:500'],
        ]);
        $permission = BookingStatus::permissionFor($data['status']);
        if (! $this->access->agencyCan($request->user(), $this->context->require(), $permission)) {
            throw ApiException::forbidden('You do not have permission to perform this action.', 'forbidden');
        }
        $booking = $this->bookings->transition($booking, $data['status'], 'staff', $request->user(), $data['note'] ?? null);

        return $this->present($request, $booking);
    }

    public function travellers(TravellersRequest $request, Booking $booking): BookingResource
    {
        return $this->present($request, $this->bookings->saveTravellers($booking, $request->travellers(), 'staff'));
    }

    /** Airline, hotel or other supplier references (shown on the confirmation once confirmed). */
    public function supplierReferences(Request $request, Booking $booking, AuditLogger $audit): BookingResource
    {
        $data = $request->validate([
            'references' => ['present', 'array', 'max:10'],
            'references.*.label' => ['required', 'string', 'max:80'],
            'references.*.reference' => ['required', 'string', 'max:80'],
            'references.*.note' => ['nullable', 'string', 'max:200'],
        ]);
        $new = array_map(fn (array $r) => array_filter([
            'label' => trim($r['label']), 'reference' => trim($r['reference']), 'note' => isset($r['note']) ? trim($r['note']) : null,
        ], fn ($v) => $v !== null && $v !== ''), $data['references']);
        $old = $booking->supplier_references ?? [];
        if ($new !== $old) {
            $booking->forceFill(['supplier_references' => $new === [] ? null : $new])->save();
            $audit->log('booking.supplier_references_updated', $booking, ['supplier_references' => $old], ['supplier_references' => $new]);
        }

        return $this->present($request, $booking);
    }

    public function destroy(Booking $booking): JsonResponse
    {
        $this->bookings->delete($booking);

        return response()->json(['message' => 'Booking deleted.']);
    }

    private function present(Request $request, Booking $booking): BookingResource
    {
        $booking->load(['customer', 'assignee', 'package', 'travellers', 'history.actor', 'quotations.items', 'payments.initiator', 'refunds.payment', 'refunds.requester', 'refunds.processor']);
        $sensitive = $this->access->agencyCan($request->user(), $this->context->require(), 'customers.view_sensitive');

        return (new BookingResource($booking))->for('staff', $sensitive);
    }
}
