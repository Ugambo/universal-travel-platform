<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\RefundResult;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Models\Refund;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refund requests and refunds. A gateway refund counts as completed only when
 * the gateway reports it processed; a refund of a manual payment is a staff
 * record that money was returned outside the platform.
 */
class RefundService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $payments,
        private readonly BookingLedger $ledger,
        private readonly AuditLogger $audit,
        private readonly PaymentNotifier $notifier,
    ) {}

    public function requestByCustomer(Booking $booking, ?string $amount, string $reason, User $user): Refund
    {
        $agency = $this->context->require();
        $refund = DB::transaction(function () use ($booking, $amount, $reason, $user) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $net = $locked->netPaidMinor();
            if ($net <= 0) {
                throw ApiException::conflict('There is no payment on this booking to refund.', 'nothing_to_refund');
            }
            if ($locked->refunds()->whereIn('status', [Refund::REQUESTED, Refund::PROCESSING])->exists()) {
                throw ApiException::conflict('A refund request for this booking is already open.', 'refund_request_open');
            }
            $cents = $amount === null ? null : Money::toMinor($amount);
            if ($cents !== null && ($cents <= 0 || $cents > $net)) {
                throw new ApiException('The amount must be more than zero and no more than '.$locked->currency.' '.Money::format($net).'.', 'refund_exceeds_paid');
            }
            $refund = tap((new Refund)->forceFill([
                'booking_id' => $locked->getKey(),
                'reference' => $this->payments->nextReference('RF'),
                'currency' => $locked->currency,
                'amount' => $cents === null ? null : Money::format($cents),
                'status' => Refund::REQUESTED,
                'reason' => $reason,
                'requested_via' => 'customer',
                'requested_by' => $user->getKey(),
            ]))->save();
            $this->audit->log('refund.requested', $refund, [], ['booking' => $locked->reference, 'amount' => $refund->amount], ['actor' => 'customer']);

            return $refund;
        });
        $this->notifier->refundRequested($agency, $booking, $refund);

        return $refund;
    }

    /**
     * Refunds part or all of one payment. When $request is given, the customer's
     * request is fulfilled by this refund.
     */
    public function refund(Payment $payment, string $amount, string $reason, User $staff, ?Refund $request = null, ?string $externalReference = null): Refund
    {
        $cents = Money::toMinor($amount);
        $config = null;
        if (! $payment->isManual()) {
            $config = PaymentGateway::query()->where('gateway', $payment->gateway)->first();
            if (! $config?->hasSecret()) {
                throw new ApiException('The gateway used for this payment is not configured, so the refund cannot be sent. Refund it in the gateway dashboard.', 'gateway_not_configured');
            }
        }

        $refund = DB::transaction(function () use ($payment, $cents, $reason, $staff, $request, $externalReference) {
            Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== Payment::SUCCEEDED) {
                throw ApiException::conflict('Only completed payments can be refunded.', 'payment_not_refundable');
            }
            if ($cents <= 0 || $cents > $locked->refundableMinor()) {
                throw new ApiException('The amount must be more than zero and no more than the refundable '.$locked->currency.' '.Money::format($locked->refundableMinor()).'.', 'refund_exceeds_payment');
            }
            if ($request) {
                $refund = Refund::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
                if ($refund->status !== Refund::REQUESTED || $refund->booking_id !== $locked->booking_id) {
                    throw ApiException::conflict('This refund request is no longer open.', 'refund_not_open');
                }
                $refund->forceFill(['decision_note' => Str::limit($reason, 500, '')]);
            } else {
                $refund = (new Refund)->forceFill([
                    'booking_id' => $locked->booking_id,
                    'reference' => $this->payments->nextReference('RF'),
                    'reason' => $reason,
                    'requested_via' => 'staff',
                    'requested_by' => $staff->getKey(),
                ]);
            }
            $refund->forceFill([
                'payment_id' => $locked->getKey(),
                'currency' => $locked->currency,
                'amount' => Money::format($cents),
                'status' => Refund::PROCESSING,
                'processed_by' => $staff->getKey(),
                'processed_at' => now(),
                'external_reference' => $externalReference,
            ])->save();
            $this->audit->log('refund.initiated', $refund, [], [
                'payment' => $locked->reference, 'amount' => $refund->amount, 'currency' => $refund->currency, 'gateway' => $locked->gateway,
            ]);

            return $refund;
        });

        if ($payment->isManual()) {
            return $this->settle($refund, new RefundResult(RefundResult::SUCCEEDED, gatewayStatus: 'recorded'));
        }

        try {
            $result = $this->gateways->get($payment->gateway)->refund($config, $payment, $refund, $cents);
        } catch (ApiException $e) {
            $refund->forceFill(['status' => Refund::FAILED, 'failure_reason' => Str::limit($e->getMessage(), 255, '')])->save();
            $this->audit->log('refund.failed', $refund, [], ['status' => Refund::FAILED], ['error' => Str::limit($e->getMessage(), 200)]);
            throw $e;
        }

        return $this->settle($refund, $result);
    }

    public function reject(Refund $refund, string $note, User $staff): Refund
    {
        $agency = $this->context->require();
        $refund = DB::transaction(function () use ($refund, $note, $staff) {
            $locked = Refund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== Refund::REQUESTED) {
                throw ApiException::conflict('This refund request is no longer open.', 'refund_not_open');
            }
            $locked->forceFill(['status' => Refund::REJECTED, 'decision_note' => $note, 'processed_by' => $staff->getKey(), 'processed_at' => now()])->save();
            $this->audit->log('refund.rejected', $locked, ['status' => Refund::REQUESTED], ['status' => Refund::REJECTED], ['note' => $note]);

            return $locked;
        });
        $this->notifier->refundRejected($agency, $refund->booking, $refund);

        return $refund;
    }

    /** Asks the gateway for the state of a refund still in progress. */
    public function refresh(Refund $refund): Refund
    {
        if ($refund->status !== Refund::PROCESSING || blank($refund->gateway_refund_id) || ! $refund->payment) {
            return $refund;
        }
        $config = PaymentGateway::query()->where('gateway', $refund->payment->gateway)->first();
        if (! $config?->hasSecret()) {
            throw new ApiException('The gateway used for this refund is not configured.', 'gateway_not_configured');
        }

        return $this->settle($refund, $this->gateways->get($refund->payment->gateway)->refundStatus($config, $refund));
    }

    /** Applies a gateway (or manual) outcome to a processing refund. Idempotent. */
    public function settle(Refund $refund, RefundResult $result): Refund
    {
        $agency = $this->context->require();
        [$refund, $booking, $completed] = DB::transaction(function () use ($refund, $result) {
            $booking = Booking::query()->whereKey($refund->booking_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($refund->payment_id)->lockForUpdate()->firstOrFail();
            $locked = Refund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill(array_filter([
                'gateway_refund_id' => $result->refundId ?? $locked->gateway_refund_id,
                'gateway_status' => $result->gatewayStatus ? Str::limit($result->gatewayStatus, 50, '') : null,
                'last_checked_at' => now(),
            ]));
            if ($locked->status !== Refund::PROCESSING) {
                $locked->save();

                return [$locked, $booking, false];
            }
            if ($result->status === RefundResult::SUCCEEDED) {
                $locked->forceFill(['status' => Refund::SUCCEEDED, 'completed_at' => now()])->save();
                $payment->forceFill(['refunded_amount' => Money::format(Money::toMinor($payment->refunded_amount) + Money::toMinor($locked->amount))])->save();
                $booking = $this->ledger->sync($booking, "Refund {$locked->reference} completed");
                $this->audit->log('refund.succeeded', $locked, ['status' => Refund::PROCESSING], ['status' => Refund::SUCCEEDED, 'amount' => $locked->amount]);

                return [$locked, $booking, true];
            }
            if ($result->status === RefundResult::FAILED) {
                $locked->forceFill(['status' => Refund::FAILED, 'failure_reason' => Str::limit($result->message ?? 'The gateway reported the refund as failed.', 255, '')])->save();
                $this->audit->log('refund.failed', $locked, ['status' => Refund::PROCESSING], ['status' => Refund::FAILED]);

                return [$locked, $booking, false];
            }
            $locked->save();

            return [$locked, $booking, false];
        });
        if ($completed) {
            $this->notifier->refundCompleted($agency, $booking, $refund);
        }

        return $refund;
    }
}
