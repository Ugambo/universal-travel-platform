<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Support\Currency;
use App\Support\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

/**
 * Stripe Checkout (https://docs.stripe.com/api). Requests are form-encoded
 * with idempotency keys. Webhooks are verified with the endpoint's signing
 * secret (whsec_…) against the Stripe-Signature header, with a 5-minute
 * timestamp tolerance against replays.
 */
class StripeGateway extends AbstractGateway
{
    public const TOLERANCE_SECONDS = 300;

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function currencies(): ?array
    {
        return null; // Stripe supports most currencies; the account decides.
    }

    public function secretMatchesMode(string $secret, string $mode): bool
    {
        $suffix = $mode === 'live' ? '_live_' : '_test_';

        return str_starts_with($secret, 'sk'.$suffix) || str_starts_with($secret, 'rk'.$suffix);
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.stripe.base_url', 'https://api.stripe.com'), '/');
    }

    protected function errorMessage(Response $response): ?string
    {
        return $response->json('error.message');
    }

    public function checkCredentials(PaymentGateway $config): CredentialCheck
    {
        return $this->checkWith(fn () => $this->http($config)->get('/v1/balance'));
    }

    public function initialize(PaymentGateway $config, Payment $payment, CheckoutContext $context): CheckoutSession
    {
        if (in_array($payment->currency, Currency::THREE_DECIMAL, true)) {
            throw new ApiException("{$payment->currency} is not supported for online payment.", 'currency_not_supported', 422);
        }
        $response = $this->send(fn () => $this->http($config)->asForm()
            ->withHeaders(['Idempotency-Key' => 'checkout-'.$payment->reference])
            ->post('/v1/checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => $payment->reference,
                'customer_email' => $context->email,
                'success_url' => $context->returnUrl,
                'cancel_url' => $context->cancelUrl,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($payment->currency),
                        'unit_amount' => Currency::toGatewayMinor($payment->amount, $payment->currency),
                        'product_data' => ['name' => $context->description],
                    ],
                ]],
                'metadata' => ['payment_reference' => $payment->reference, 'booking_reference' => $context->bookingReference],
                'payment_intent_data' => ['metadata' => ['payment_reference' => $payment->reference]],
            ]));
        $url = $response->json('url');
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ApiException('Stripe did not return a checkout link.', 'gateway_error', 502);
        }

        return new CheckoutSession($url, (string) $response->json('id'));
    }

    public function verify(PaymentGateway $config, Payment $payment): VerificationResult
    {
        if (blank($payment->gateway_session_id)) {
            return new VerificationResult(VerificationResult::PENDING);
        }
        $session = (array) $this->send(fn () => $this->http($config)->get('/v1/checkout/sessions/'.rawurlencode($payment->gateway_session_id)))->json();
        $paymentStatus = (string) ($session['payment_status'] ?? '');
        $state = (string) ($session['status'] ?? '');
        $currency = isset($session['currency']) ? strtoupper((string) $session['currency']) : null;
        $intent = $session['payment_intent'] ?? null;
        $intentId = is_array($intent) ? ($intent['id'] ?? null) : $intent;

        $status = match (true) {
            $paymentStatus === 'paid' => VerificationResult::SUCCEEDED,
            $state === 'expired' => VerificationResult::CANCELLED,
            $state === 'complete' => VerificationResult::PROCESSING, // e.g. bank debits still clearing
            default => VerificationResult::PENDING,
        };

        return new VerificationResult(
            $status,
            isset($session['amount_total']) && $currency ? Currency::fromGatewayMinor((int) $session['amount_total'], $currency) : null,
            $currency,
            $intentId ? (string) $intentId : null,
            trim("{$state}/{$paymentStatus}", '/'),
            null,
            'card',
            $status === VerificationResult::SUCCEEDED ? CarbonImmutable::now() : null,
        );
    }

    public function parseWebhook(PaymentGateway $config, Request $request): WebhookEvent
    {
        $secret = (string) $config->webhook_secret;
        $raw = $request->getContent();
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', (string) $request->header('Stripe-Signature', '')) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $timestamp = ctype_digit($v) ? (int) $v : null;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if ($secret === '' || $timestamp === null || $signatures === [] || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            throw new InvalidWebhookSignature('Invalid or expired Stripe signature.');
        }
        $expected = hash_hmac('sha256', "{$timestamp}.{$raw}", $secret);
        if (! collect($signatures)->contains(fn ($s) => hash_equals($expected, $s))) {
            throw new InvalidWebhookSignature('Invalid Stripe signature.');
        }

        $event = json_decode($raw, true);
        $type = (string) ($event['type'] ?? 'unknown');
        $object = (array) ($event['data']['object'] ?? []);
        $key = (string) ($event['id'] ?? 'sha256:'.hash('sha256', $raw));

        return match (true) {
            str_starts_with($type, 'checkout.session.') => new WebhookEvent($key, $type,
                paymentReference: $object['client_reference_id'] ?? ($object['metadata']['payment_reference'] ?? null)),
            $type === 'charge.refunded' => new WebhookEvent($key, $type,
                transactionId: is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : null),
            str_starts_with($type, 'refund.') || str_starts_with($type, 'charge.refund.') => new WebhookEvent($key, $type,
                refundId: isset($object['id']) ? (string) $object['id'] : null),
            default => new WebhookEvent($key, $type),
        };
    }

    public function refund(PaymentGateway $config, Payment $payment, Refund $refund, int $amountCents): RefundResult
    {
        if (blank($payment->gateway_transaction_id)) {
            throw new ApiException('This payment has no Stripe payment intent to refund.', 'refund_not_possible', 409);
        }
        $response = $this->send(fn () => $this->http($config)->asForm()
            ->withHeaders(['Idempotency-Key' => 'refund-'.$refund->reference])
            ->post('/v1/refunds', [
                'payment_intent' => $payment->gateway_transaction_id,
                'amount' => Currency::toGatewayMinor(Money::format($amountCents), $payment->currency),
                'metadata' => ['refund_reference' => $refund->reference],
            ]));

        return $this->refundResult((array) $response->json());
    }

    public function refundStatus(PaymentGateway $config, Refund $refund): RefundResult
    {
        return $this->refundResult((array) $this->send(fn () => $this->http($config)->get('/v1/refunds/'.rawurlencode((string) $refund->gateway_refund_id)))->json());
    }

    private function refundResult(array $data): RefundResult
    {
        $gatewayStatus = (string) ($data['status'] ?? '');

        return new RefundResult(
            match ($gatewayStatus) {
                'succeeded' => RefundResult::SUCCEEDED,
                'failed', 'canceled' => RefundResult::FAILED,
                default => RefundResult::PROCESSING, // pending, requires_action
            },
            isset($data['id']) ? (string) $data['id'] : null,
            $gatewayStatus,
            isset($data['failure_reason']) ? (string) $data['failure_reason'] : null,
        );
    }
}
