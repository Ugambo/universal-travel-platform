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
        $this->mail->toContact($booking, new BookingMessage('payment.requested',
            "Payment for booking {$booking->reference}",
            array_filter([
                "{$agency->name} is ready to take payment for booking {$booking->reference}.",
                'Amount outstanding: '.$this->money($booking->currency, $booking->outstanding()),
                $deposit ? 'A deposit of '.$this->money($booking->currency, $booking->deposit_amount).' is enough to secure the booking.' : null,
                'Sign in to your account to pay online, or follow the payment instructions shown there.',
            ]),
            'Pay now', $this->mail->portalUrl($agency, $booking),
        ));
    }

    public function paymentReceived(Agency $agency, Booking $booking, Payment $payment): void
    {
        $how = $payment->isManual() ? 'recorded by the agency' : 'verified with '.ucfirst($payment->gateway);
        $this->mail->toContact($booking, new BookingMessage('payment.succeeded',
            "Payment received for booking {$booking->reference}",
            [
                'We received your payment of '.$this->money($payment->currency, $payment->amount)." ({$how}).",
                "Receipt number: {$payment->receipt_number}.",
                Money::toMinor($booking->outstanding()) > 0
                    ? 'Amount still outstanding: '.$this->money($booking->currency, $booking->outstanding()).'.'
                    : 'Your booking is fully paid. The agency will confirm it once all arrangements are in place.',
            ],
            'View booking', $this->mail->portalUrl($agency, $booking),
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
        $this->mail->toContact($booking, new BookingMessage('payment.failed',
            "Payment not completed for booking {$booking->reference}",
            [
                'Your payment of '.$this->money($payment->currency, $payment->amount).' was not completed, and you have not been charged for it.',
                'You can try again from your account, or contact the agency.',
            ],
            'View booking', $this->mail->portalUrl($agency, $booking),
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
            array_filter([
                "{$booking->contact_name} asked for a refund ({$refund->reference}).",
                $refund->amount ? 'Amount: '.$this->money($refund->currency, $refund->amount) : 'Amount: everything refundable',
                "Reason: {$refund->reason}",
            ]),
            'Open booking', $this->mail->adminUrl($agency, $booking),
        ));
    }

    public function refundCompleted(Agency $agency, Booking $booking, Refund $refund): void
    {
        $this->mail->toContact($booking, new BookingMessage('refund.succeeded',
            "Refund {$refund->reference} completed",
            [
                'A refund of '.$this->money($refund->currency, $refund->amount)." for booking {$booking->reference} has been completed.",
                'Depending on your bank or payment method, it can take several working days to appear.',
            ],
            'View booking', $this->mail->portalUrl($agency, $booking),
        ));
    }

    public function refundRejected(Agency $agency, Booking $booking, Refund $refund): void
    {
        $this->mail->toContact($booking, new BookingMessage('refund.rejected',
            "Refund request {$refund->reference}",
            array_filter([
                "{$agency->name} has declined your refund request for booking {$booking->reference}.",
                $refund->decision_note ? "Reason: {$refund->decision_note}" : null,
                'Contact the agency if you have questions.',
            ]),
            'View booking', $this->mail->portalUrl($agency, $booking),
        ));
    }

    private function money(string $currency, string|int|float|null $amount): string
    {
        return $currency.' '.number_format((float) $amount, 2);
    }
}
