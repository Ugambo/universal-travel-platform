<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Gateways\CheckoutContext;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\VerificationResult;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Support\DocumentNumbers;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Collecting money for bookings.
 *
 * - Amounts are always computed here from the booking, never taken from the client.
 * - A payment becomes "succeeded" only after the gateway's API confirms it
 *   (verify()), or when a staff member with payments.record records money
 *   received offline (recordManual()), which is labelled as such everywhere.
 * - Every change happens in a transaction with the booking row locked.
 */
class PaymentService
{
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** A pending checkout is reused for this long instead of opening a second one. */
    private const REUSE_MINUTES = 30;

    public const MANUAL_METHODS = ['bank_transfer', 'cash', 'pos', 'cheque', 'mobile_money', 'other'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly GatewayRegistry $gateways,
        private readonly BookingLedger $ledger,
        private readonly AuditLogger $audit,
        private readonly PaymentNotifier $notifier,
        private readonly AgencyUrlService $urls,
        private readonly DocumentNumbers $numbers,
        private readonly AgencySettingsService $settings,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** @return array<string, int> purpose => amount in cents that the customer may pay now */
    public function payableOptions(Booking $booking): array
    {
        if (! in_array($booking->status, BookingStatus::PAYABLE, true) || $booking->outstandingMinor() <= 0) {
            return [];
        }
        $net = Money::toMinor($booking->amount_paid);
        $outstanding = $booking->outstandingMinor();
        $deposit = Money::toMinor($booking->deposit_amount ?? '0');

        if ($deposit > 0 && $net < $deposit) {
            return ['deposit' => min($deposit - $net, $outstanding), 'full' => $outstanding];
        }

        return [$net > 0 ? 'balance' : 'full' => $outstanding];
    }

    /** Gateways enabled by the agency that can charge in this currency. */
    public function availableGateways(string $currency): Collection
    {
        if (! $this->subscriptions->featureEnabled($this->context->require(), 'online_payments')) {
            return collect();
        }

        return PaymentGateway::query()->where('is_enabled', true)->orderBy('gateway')->get()
            ->filter(function (PaymentGateway $g) use ($currency) {
                $supported = $this->gateways->get($g->gateway)->currencies();

                return $g->hasSecret()
                    && PlatformSettings::gatewayOffered($g->gateway)
                    && ($supported === null || in_array($currency, $supported, true))
                    && (empty($g->currencies) || in_array($currency, $g->currencies, true));
            })->values();
    }

    /** What the portal shows in the "Pay" panel. */
    public function checkoutOptions(Booking $booking): array
    {
        $options = $this->payableOptions($booking);
        $settings = $this->settings->all($this->context->require());

        return [
            'payable' => $options !== [],
            'in_progress' => $booking->payments()->where('status', Payment::PROCESSING)->exists(),
            'currency' => $booking->currency,
            'outstanding' => $booking->outstanding(),
            'options' => collect($options)->map(fn ($cents, $purpose) => ['purpose' => $purpose, 'amount' => Money::format($cents)])->values(),
            'gateways' => $options === [] ? [] : $this->availableGateways($booking->currency)
                ->map(fn (PaymentGateway $g) => ['key' => $g->gateway, 'label' => $this->gateways->get($g->gateway)->label(), 'test_mode' => $g->mode !== 'live'])->values(),
            'bank_transfer_instructions' => $settings['payments']['bank_transfer_instructions'] ?? null,
        ];
    }

    /** Starts a hosted checkout. Returns the payment with checkout_url set. */
    public function initiate(Booking $booking, string $purpose, string $gatewayKey, User $actor, string $actorType): Payment
    {
        $agency = $this->context->require();
        $adapter = $this->gateways->get($gatewayKey);
        $config = $this->availableGateways($booking->currency)->firstWhere('gateway', $gatewayKey)
            ?? throw new ApiException("{$adapter->label()} is not available for payments in {$booking->currency}.", 'gateway_unavailable');

        $payment = DB::transaction(function () use ($booking, $purpose, $gatewayKey, $config, $actor, $actorType) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, BookingStatus::PAYABLE, true)) {
                throw ApiException::conflict('This booking is not awaiting payment.', 'booking_not_payable');
            }
            if ($locked->payments()->where('status', Payment::PROCESSING)->exists()) {
                throw ApiException::conflict('A payment for this booking is still being processed. Please wait for it to complete.', 'payment_in_progress');
            }
            $amount = $this->payableOptions($locked)[$purpose]
                ?? throw new ApiException('This payment option is not available for the booking.', 'payment_option_unavailable');

            $reusable = $locked->payments()
                ->where('status', Payment::PENDING)->where('gateway', $gatewayKey)->where('purpose', $purpose)
                ->whereNotNull('checkout_url')->where('created_at', '>=', now()->subMinutes(self::REUSE_MINUTES))
                ->orderByDesc('id')->first();
            if ($reusable && Money::toMinor($reusable->amount) === $amount) {
                return $reusable;
            }

            return tap((new Payment)->forceFill([
                'booking_id' => $locked->getKey(),
                'customer_id' => $locked->customer_id,
                'reference' => $this->nextReference('PAY'),
                'gateway' => $gatewayKey,
                'mode' => $config->mode,
                'purpose' => $purpose,
                'currency' => $locked->currency,
                'amount' => Money::format($amount),
                'status' => Payment::PENDING,
                'actor_type' => $actorType,
                'initiated_by' => $actor->getKey(),
            ]))->save();
        });

        if ($payment->checkout_url) {
            return $payment;
        }

        $base = $this->urls->frontendBase($agency)."/account/bookings/{$booking->reference}/payment?payment={$payment->reference}";
        $purposeLabel = ['full' => 'full payment', 'deposit' => 'deposit', 'balance' => 'balance'][$purpose] ?? $purpose;
        $context = new CheckoutContext(
            email: $booking->contact_email,
            customerName: $booking->contact_name,
            description: Str::limit("Booking {$booking->reference}".($booking->package_title ? " – {$booking->package_title}" : '')." ({$purposeLabel})", 200, ''),
            returnUrl: $base,
            cancelUrl: $base.'&cancelled=1',
            agencyName: $agency->name,
            bookingReference: $booking->reference,
        );

        try {
            $session = $adapter->initialize($config, $payment, $context);
        } catch (ApiException|\InvalidArgumentException $e) {
            $payment->forceFill(['status' => Payment::FAILED, 'failure_reason' => Str::limit('Checkout could not be started: '.$e->getMessage(), 255)])->save();
            $this->audit->log('payment.checkout_failed', $payment, [], ['gateway' => $gatewayKey], ['error' => Str::limit($e->getMessage(), 200)]);
            throw $e instanceof ApiException ? $e : new ApiException($e->getMessage(), 'currency_not_supported');
        }

        $payment->forceFill(['checkout_url' => $session->url, 'gateway_session_id' => $session->sessionId])->save();
        $this->audit->log('payment.initiated', $payment, [], [
            'booking' => $booking->reference, 'gateway' => $gatewayKey, 'amount' => $payment->amount, 'currency' => $payment->currency, 'purpose' => $purpose,
        ], ['actor' => $actorType]);

        return $payment;
    }

    /**
     * Asks the gateway for the payment's real state and applies it. The only way
     * an online payment becomes "succeeded". Final states are never re-opened.
     */
    public function verify(Payment $payment): Payment
    {
        if ($payment->isManual() || ! $payment->isOpen()) {
            return $payment;
        }
        $config = PaymentGateway::query()->where('gateway', $payment->gateway)->first();
        if (! $config?->hasSecret()) {
            throw new ApiException('The payment gateway used for this payment is no longer configured, so it cannot be verified.', 'gateway_not_configured');
        }

        return $this->apply($payment, $this->gateways->get($payment->gateway)->verify($config, $payment));
    }

    public function apply(Payment $payment, VerificationResult $result): Payment
    {
        $agency = $this->context->require();
        $outcome = DB::transaction(function () use ($payment, $result, $agency) {
            $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill(array_filter([
                'last_checked_at' => now(),
                'gateway_status' => $result->gatewayStatus ? Str::limit($result->gatewayStatus, 50, '') : null,
                'gateway_message' => $result->message ? Str::limit($result->message, 255, '') : null,
            ]));
            if (! $locked->isOpen()) {
                $locked->save();

                return [$locked, $booking, null];
            }

            $event = null;
            switch ($result->status) {
                case VerificationResult::SUCCEEDED:
                    $problems = [];
                    if ($result->currency !== $locked->currency) {
                        $problems[] = "currency {$result->currency} instead of {$locked->currency}";
                    }
                    if ($result->amountMinor !== Money::toMinor($locked->amount)) {
                        $problems[] = 'amount '.($result->amountMinor === null ? 'unknown' : Money::format($result->amountMinor))." instead of {$locked->amount}";
                    }
                    $reused = $result->transactionId !== null && Payment::query()
                        ->where('gateway', $locked->gateway)->where('gateway_transaction_id', $result->transactionId)
                        ->whereKeyNot($locked->getKey())->exists();
                    if ($reused) {
                        $problems[] = "transaction {$result->transactionId} is already credited to another payment";
                    }
                    $locked->forceFill([
                        'gateway_transaction_id' => $reused ? null : $result->transactionId,
                        'method' => $result->channel ? Str::limit($result->channel, 30, '') : $locked->method,
                        'paid_at' => $result->paidAt ?? now(),
                        'verified_at' => now(),
                    ]);
                    if ($problems !== []) {
                        $locked->forceFill(['status' => Payment::NEEDS_REVIEW, 'failure_reason' => Str::limit('Gateway reported '.implode('; ', $problems).'.', 255, '')])->save();
                        $this->audit->log('payment.needs_review', $locked, [], ['status' => Payment::NEEDS_REVIEW], ['problems' => $problems]);
                        $event = 'needs_review';
                        break;
                    }
                    $locked->forceFill([
                        'status' => Payment::SUCCEEDED,
                        'receipt_number' => $this->numbers->next($agency, 'receipt', 'RCT'),
                    ])->save();
                    $booking = $this->ledger->sync($booking, "Payment {$locked->reference} verified with ".ucfirst($locked->gateway));
                    $this->audit->log('payment.succeeded', $locked, [], ['status' => Payment::SUCCEEDED, 'amount' => $locked->amount, 'currency' => $locked->currency, 'transaction' => $locked->gateway_transaction_id]);
                    $event = 'succeeded';
                    break;

                case VerificationResult::PROCESSING:
                    $locked->forceFill(['status' => Payment::PROCESSING])->save();
                    $booking = $this->ledger->sync($booking, "Payment {$locked->reference} is being processed by ".ucfirst($locked->gateway));
                    break;

                case VerificationResult::FAILED:
                case VerificationResult::CANCELLED:
                    $locked->forceFill([
                        'status' => $result->status === VerificationResult::FAILED ? Payment::FAILED : Payment::CANCELLED,
                        'failure_reason' => Str::limit($result->message ?? ($result->status === VerificationResult::FAILED ? 'The payment was declined or failed.' : 'The checkout was not completed.'), 255, ''),
                    ])->save();
                    $booking = $this->ledger->sync($booking, "Payment {$locked->reference} {$locked->status}");
                    $this->audit->log("payment.{$locked->status}", $locked, [], ['status' => $locked->status]);
                    $event = $result->status === VerificationResult::FAILED ? 'failed' : null;
                    break;

                default: // still pending at the gateway
                    $locked->save();
            }

            return [$locked, $booking, $event];
        });

        [$payment, $booking, $event] = $outcome;
        match ($event) {
            'succeeded' => $this->notifier->paymentReceived($agency, $booking, $payment),
            'failed' => $this->notifier->paymentFailed($agency, $booking, $payment),
            'needs_review' => $this->notifier->paymentNeedsReview($agency, $booking, $payment),
            default => null,
        };

        return $payment;
    }

    /** Staff record of money received outside the platform (bank transfer, cash...). */
    public function recordManual(Booking $booking, array $data, User $staff): Payment
    {
        $agency = $this->context->require();
        [$payment, $booking] = DB::transaction(function () use ($booking, $data, $staff, $agency) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, BookingStatus::PAYABLE, true)) {
                throw ApiException::conflict('Payments can only be recorded for bookings awaiting payment or confirmed with a balance outstanding.', 'booking_not_payable');
            }
            $amount = Money::toMinor($data['amount']);
            if ($amount <= 0 || $amount > $locked->outstandingMinor()) {
                throw new ApiException('The amount must be more than zero and no more than the outstanding '.$locked->currency.' '.$locked->outstanding().'.', 'amount_exceeds_outstanding');
            }
            $net = Money::toMinor($locked->amount_paid);
            $payment = tap((new Payment)->forceFill([
                'booking_id' => $locked->getKey(),
                'customer_id' => $locked->customer_id,
                'reference' => $this->nextReference('PAY'),
                'gateway' => Payment::MANUAL,
                'method' => $data['method'],
                'purpose' => $amount >= $locked->outstandingMinor() ? ($net > 0 ? 'balance' : 'full') : ($net > 0 ? 'balance' : 'deposit'),
                'currency' => $locked->currency,
                'amount' => Money::format($amount),
                'status' => Payment::SUCCEEDED,
                'external_reference' => $data['external_reference'] ?? null,
                'note' => $data['note'] ?? null,
                'actor_type' => 'staff',
                'initiated_by' => $staff->getKey(),
                'paid_at' => Carbon::parse($data['paid_at'], $agency->timezone ?: 'UTC')->setTime(12, 0),
                'verified_at' => now(),
                'receipt_number' => $this->numbers->next($agency, 'receipt', 'RCT'),
            ]))->save();
            $booking = $this->ledger->sync($locked, "Payment {$payment->reference} recorded by {$staff->name}");
            $this->audit->log('payment.recorded', $payment, [], [
                'booking' => $locked->reference, 'amount' => $payment->amount, 'currency' => $payment->currency,
                'method' => $payment->method, 'external_reference' => $payment->external_reference,
            ]);

            return [$payment, $booking];
        });
        $this->notifier->paymentReceived($agency, $booking, $payment);

        return $payment;
    }

    /** Withdraws a manual record entered in error. Gateway payments cannot be voided: refund them instead. */
    public function void(Payment $payment, string $reason, User $staff): Payment
    {
        if (! $payment->isManual()) {
            throw ApiException::conflict('Only payments recorded manually can be voided. Refund a gateway payment instead.', 'payment_not_voidable');
        }

        return DB::transaction(function () use ($payment, $reason, $staff) {
            $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== Payment::SUCCEEDED || Money::toMinor($locked->refunded_amount) > 0 || $locked->refunds()->whereIn('status', ['processing'])->exists()) {
                throw ApiException::conflict('This payment can no longer be voided.', 'payment_not_voidable');
            }
            $locked->forceFill(['status' => Payment::VOIDED, 'voided_at' => now(), 'voided_by' => $staff->getKey(), 'void_reason' => $reason])->save();
            $this->ledger->sync($booking, "Payment {$locked->reference} voided: {$reason}");
            $this->audit->log('payment.voided', $locked, ['status' => Payment::SUCCEEDED], ['status' => Payment::VOIDED], ['reason' => $reason]);

            return $locked;
        });
    }

    /** Sets an optional deposit and e-mails the customer that payment can be made. */
    public function requestPayment(Booking $booking, ?string $deposit, User $staff): Booking
    {
        $agency = $this->context->require();
        $booking = DB::transaction(function () use ($booking, $deposit) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, BookingStatus::PAYABLE, true) || $locked->outstandingMinor() <= 0) {
                throw ApiException::conflict('This booking has nothing to pay at the moment.', 'booking_not_payable');
            }
            $cents = $deposit === null ? 0 : Money::toMinor($deposit);
            if ($cents > 0 && $cents >= Money::toMinor($locked->total)) {
                throw new ApiException('A deposit must be less than the booking total.', 'invalid_deposit');
            }
            $old = $locked->deposit_amount;
            $locked->forceFill(['deposit_amount' => $cents > 0 ? Money::format($cents) : null])->save();
            $this->audit->log('booking.payment_requested', $locked, ['deposit_amount' => $old], ['deposit_amount' => $locked->deposit_amount]);

            return $locked;
        });
        $this->notifier->paymentRequested($agency, $booking);

        return $booking;
    }

    public function nextReference(string $prefix): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $reference = "{$prefix}-{$code}";
            $table = $prefix === 'PAY' ? 'payments' : 'refunds';
        } while (DB::table($table)->where('reference', $reference)->exists());

        return $reference;
    }
}
