<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Http\Requests\TravellersRequest;
use App\Modules\Bookings\Http\Resources\BookingResource;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Bookings\Services\QuotationService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\SavedTravellerService;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in customer's own bookings. Requires a verified e-mail address,
 * and every lookup is constrained to the customer's own CRM record, so another
 * customer's reference is a 404.
 */
class CustomerBookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings, private readonly QuotationService $quotations) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = $this->own($request)->latest()->latest('id')->paginate(20);

        return BookingResource::collection($bookings->through(fn (Booking $b) => (new BookingResource($b))->for('customer')));
    }

    public function show(Request $request, string $reference): BookingResource
    {
        return $this->present($this->find($request, $reference));
    }

    public function travellers(TravellersRequest $request, string $reference): BookingResource
    {
        $booking = $this->bookings->saveTravellers($this->find($request, $reference), $request->travellers(), 'customer');
        if ($request->saveToProfile() && $booking->customer) {
            app(SavedTravellerService::class)->saveFromBooking($booking->customer, $booking);
        }

        return $this->present($booking);
    }

    public function respond(Request $request, string $reference, int $quotation): BookingResource
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $booking = $this->find($request, $reference);
        $q = Quotation::query()->where('booking_id', $booking->getKey())->whereKey($quotation)->where('status', '!=', Quotation::DRAFT)->first()
            ?? throw ApiException::notFound('Quotation not found.');
        $this->quotations->respond($q, $data['accept'], $data['note'] ?? null, $request->user());

        return $this->present($booking->refresh());
    }

    /** @return Builder<Booking> */
    private function own(Request $request): Builder
    {
        $user = $request->user();
        if ($user->email_verified_at === null) {
            throw ApiException::forbidden('Confirm your e-mail address to see your bookings.', 'email_verification_required');
        }
        $customerId = Customer::query()->where('user_id', $user->getKey())->value('id');

        return Booking::query()->where('customer_id', $customerId ?? 0);
    }

    public function find(Request $request, string $reference): Booking
    {
        return $this->own($request)->where('reference', $reference)->first()
            ?? throw ApiException::notFound('Booking not found.');
    }

    public function present(Booking $booking): BookingResource
    {
        // The customer's own passports are shown masked here too: the portal never needs them back in full.
        return (new BookingResource($booking->load(['package', 'travellers', 'history', 'quotations.items', 'payments', 'refunds.payment'])))->for('customer');
    }
}
