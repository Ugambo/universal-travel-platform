<?php

namespace App\Modules\Payments\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Bookings\Services\BookingNotifier;
use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;

/** Payment and refund e-mails. Wording never claims more than what was verified. */
class PaymentNotifier
{
    public function __construct(private readonly BookingNotifier $mail) {}

    public function paymentRequested(Agency $agency, Booking $booking): void
    {
        $deposit = $booking->deposit_amount && Money::toMinor($booking->deposit_amount) > 0;
        $this->mail->toContact($booking, fn () => new BookingMessage('payment.requested',
            __('Payment for booking :reference', ['reference' => $booking->reference]),
            array_values(array_filter([
                __(':agency is ready to take payment for booking :reference.', ['agency' => $agency->name, 'reference' => $booking->reference]),
                __('Amount outstanding: :amount', ['amount' => $this->money($booking->currency, $booking->outstanding())]),
                $deposit ? __('A deposit of :amount is enough to secure the booking.', ['amount' => $this->money($booking->currency, $booking->deposit_amount)]) : null,
                __('Sign in to your account to pay online, or follow the payment instructions shown there.'),
            ])),
            __('Pay now'), $this->mail->portalUrl($agency, $booking),
        ));
    }

    public function paymentReceived(Agency $agency, Booking $booking, Payment $payment): void
    {
        $how = $payment->isManual() ? 'recorded by the agency' : 'verified with '.ucfirst($payment->gateway);
        $this->mail->toContact($booking, fn () => new BookingMessage('payment.succeeded',
            __('Payment received for booking :reference', ['reference' => $booking->reference]),
            [
                $payment->isManual()
                    ? __('We received your payment of :amount (recorded by the agency).', ['amount' => $this->money($payment->currency, $payment->amount)])
                    : __('We received your payment of :amount (verified with :gateway).', ['amount' => $this->money($payment->currency, $payment->amount), 'gateway' => ucfirst($payment->gateway)]),
                __('Receipt number: :number.', ['number' => $payment->receipt_number]),
                Money::toMinor($booking->outstanding()) > 0
                    ? __('Amount still outstanding: :amount.', ['amount' => $this->money($booking->currency, $booking->outstanding())])
                    : __('Your booking is fully paid. The agency will confirm it once all arrangements are in place.'),
            ],
            __('View booking'), $this->mail->portalUrl($agency, $booking),
        ));
        $this->mail->toAgency($agency, new BookingMessage('payment.succeeded',
            "Payment {$payment->reference} received for {$booking->reference}",
            [
                $this->money($payment->currency, $payment->amount)." {$how}.",
                'Outstanding: '.$this->money($booking->currency, $booking->outstanding()).'.',
            ],
            'Open booking', $this->mail->adminUrl($agency, $booking),
        ));
    }

    public function paymentFailed(Agency $agency, Booking $booking, Payment $payment): void
    {
        $this->mail->toContact($booking, fn () => new BookingMessage('payment.failed',
            __('Payment not completed for booking :reference', ['reference' => $booking->reference]),
            [
                __('Your payment of :amount was not completed, and you have not been charged for it.', ['amount' => $this->money($payment->currency, $payment->amount)]),
                __('You can try again from your account, or contact the agency.'),
            ],
            __('View booking'), $this->mail->portalUrl($agency, $booking),
        ));
    }

    public function paymentNeedsReview(Agency $agency, Booking $booking, Payment $payment): void
    {
        $this->mail->toAgency($agency, new BookingMessage('payment.needs_review',
            "Payment {$payment->reference} needs review",
            [
                "The gateway reported a payment for booking {$booking->reference} that does not match what was expected.",
                "Details: {$payment->failure_reason}",
                'It has not been counted towards the booking. Check it in the gateway dashboard and refund it there if needed.',
            ],
            'Open booking', $this->mail->adminUrl($agency, $booking),
        ));
    }

    public function refundRequested(Agency $agency, Booking $booking, Refund $refund): void
    {
        $this->mail->toAgency($agency, new BookingMessage('refund.requested',
            "Refund requested for booking {$booking->reference}",
            [
                "{$booking->contact_name} asked for a refund ({$refund->reference}).",
                $refund->amount ? 'Amount: '.$this->money($refund->currency, $refund->amount) : 'Amount: everything refundable',
                "Reason: {$refund->reason}",
            ],
            'Open booking', $this->mail->adminUrl($agency, $booking),
        ));
    }

    public function refundCompleted(Agency $agency, Booking $booking, Refund $refund): void
    {
        $this->mail->toContact($booking, fn () => new BookingMessage('refund.succeeded',
            __('Refund :reference completed', ['reference' => $refund->reference]),
            [
                __('A refund of :amount for booking :reference has been completed.', ['amount' => $this->money($refund->currency, $refund->amount), 'reference' => $booking->reference]),
                __('Depending on your bank or payment method, it can take several working days to appear.'),
            ],
            __('View booking'), $this->mail->portalUrl($agency, $booking),
        ));
    }

    public function refundRejected(Agency $agency, Booking $booking, Refund $refund): void
    {
        $this->mail->toContact($booking, fn () => new BookingMessage('refund.rejected',
            __('Refund request :reference', ['reference' => $refund->reference]),
            array_values(array_filter([
                __(':agency has declined your refund request for booking :reference.', ['agency' => $agency->name, 'reference' => $booking->reference]),
                $refund->decision_note ? __('Reason: :reason', ['reason' => $refund->decision_note]) : null,
                __('Contact the agency if you have questions.'),
            ])),
            __('View booking'), $this->mail->portalUrl($agency, $booking),
        ));
    }

    private function money(string $currency, string|int|float|null $amount): string
    {
        return $currency.' '.number_format((float) $amount, 2);
    }
}
