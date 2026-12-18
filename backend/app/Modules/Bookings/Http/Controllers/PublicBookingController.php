<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Bookings\Http\Requests\PublicBookingRequest;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/** Booking requests from the agency website (enquiry mode). */
class PublicBookingController extends Controller
{
    public function __invoke(PublicBookingRequest $request, BookingService $bookings, TenantContext $context): JsonResponse
    {
        $data = $request->validated();
        unset($data['website']);

        // A signed-in customer of THIS agency books under their own record.
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if ($user && (! $user->isCustomer() || (int) $user->agency_id !== $context->id())) {
            $user = null;
        }
        $booking = $bookings->requestFromWebsite($data, $user);

        // Deliberately minimal: a guest learns nothing about existing records.
        return response()->json([
            'message' => 'Thank you. Your request has been received. The agency will review it and send you a quotation; this is not yet a confirmed booking.',
            'data' => ['reference' => $booking->reference, 'status' => $booking->status],
        ], 201);
    }
}
