<?php

namespace App\Modules\Payments\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;

/**
 * Recomputes a booking's money from its payment and refund rows (the source
 * of truth) and applies the resulting system status changes. Call with the
 * booking row locked, inside a transaction.
 */
class BookingLedger
{
    public function __construct(private readonly BookingService $bookings) {}

    public function sync(Booking $booking, string $note): Booking
    {
        $paid = Payment::query()->where('booking_id', $booking->getKey())->where('status', Payment::SUCCEEDED)->get()
            ->sum(fn (Payment $p) => Money::toMinor($p->amount));
        $refunded = Refund::query()->where('booking_id', $booking->getKey())->where('status', Refund::SUCCEEDED)->get()
            ->sum(fn (Refund $r) => Money::toMinor($r->amount));
        $processing = Payment::query()->where('booking_id', $booking->getKey())->where('status', Payment::PROCESSING)->exists();
        $total = Money::toMinor($booking->total);
        $net = $paid - $refunded;

        $booking->forceFill([
            'amount_paid' => Money::format($paid),
            'amount_refunded' => Money::format($refunded),
            'payment_status' => match (true) {
                $paid === 0 => 'unpaid',
                $net <= 0 => 'refunded',
                $refunded > 0 => 'partially_refunded',
                $total > 0 && $net > $total => 'overpaid',
                $total > 0 && $net >= $total => 'paid',
                default => 'partially_paid',
            },
        ])->save();

        $status = $booking->status;
        $target = match (true) {
            in_array($status, [BookingStatus::AWAITING_PAYMENT, BookingStatus::PAYMENT_PROCESSING], true) && $total > 0 && $paid >= $total => BookingStatus::PAID,
            $status === BookingStatus::AWAITING_PAYMENT && $processing => BookingStatus::PAYMENT_PROCESSING,
            $status === BookingStatus::PAYMENT_PROCESSING && ! $processing => BookingStatus::AWAITING_PAYMENT,
            $status === BookingStatus::PAID && $paid < $total => BookingStatus::AWAITING_PAYMENT, // a manual record was voided
            in_array($status, [BookingStatus::CANCELLED, BookingStatus::FAILED], true) && $paid > 0 && $net <= 0 => BookingStatus::REFUNDED,
            default => null,
        };
        if ($target !== null) {
            $booking = $this->bookings->transition($booking, $target, 'system', null, $note, system: true);
        }

        return $booking->refresh();
    }
}
