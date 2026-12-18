<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Support\Currency;
use App\Support\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

/**
 * Paystack (https://paystack.com/docs/api/). Amounts are sent in the
 * currency's subunit. Webhooks are signed with HMAC-SHA512 of the raw body
 * using the secret key (x-paystack-signature).
 */
class PaystackGateway extends AbstractGateway
{
    public function key(): string
    {
        return 'paystack';
    }

    public function label(): string
    {
        return 'Paystack';
    }

    public function currencies(): ?array
    {
        return ['NGN', 'GHS', 'ZAR', 'KES', 'USD'];
    }

    public function secretMatchesMode(string $secret, string $mode): bool
    {
        return str_starts_with($secret, $mode === 'live' ? 'sk_live_' : 'sk_test_');
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');
    }

    protected function errorMessage(Response $response): ?string
    {
        return $response->json('message');
    }

    public function checkCredentials(PaymentGateway $config): CredentialCheck
    {
        return $this->checkWith(fn () => $this->http($config)->get('/transaction', ['perPage' => 1]));
    }

    public function initialize(PaymentGateway $config, Payment $payment, CheckoutContext $context): CheckoutSession
    {
        $response = $this->send(fn () => $this->http($config)->post('/transaction/initialize', [
            'email' => $context->email,
            'amount' => Currency::toGatewayMinor($payment->amount, $payment->currency),
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'callback_url' => $context->returnUrl,
            'metadata' => [
                'payment_reference' => $payment->reference,
                'booking_reference' => $context->bookingReference,
                'cancel_action' => $context->cancelUrl,
            ],
        ]));
        $url = $response->json('data.authorization_url');
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ApiException('Paystack did not return a checkout link.', 'gateway_error', 502);
        }

        return new CheckoutSession($url, $response->json('data.access_code'));
    }

    public function verify(PaymentGateway $config, Payment $payment): VerificationResult
    {
        $response = $this->send(fn () => $this->http($config)->get('/transaction/verify/'.rawurlencode($payment->reference)), [400, 404]);
        if (! $response->successful() || $response->json('status') !== true) {
            // Paystack answers 400/404 for a reference that has no transaction yet.
            return new VerificationResult(VerificationResult::PENDING, message: $response->json('message'));
        }
        $data = (array) $response->json('data');
        $gatewayStatus = (string) ($data['status'] ?? '');
        $status = match ($gatewayStatus) {
            'success' => VerificationResult::SUCCEEDED,
            'failed', 'reversed' => VerificationResult::FAILED,
            'abandoned' => VerificationResult::PENDING,
            'ongoing', 'pending', 'processing', 'queued' => VerificationResult::PROCESSING,
            default => VerificationResult::PENDING,
        };
        $currency = isset($data['currency']) ? strtoupper((string) $data['currency']) : null;

        return new VerificationResult(
            $status,
            isset($data['amount']) && $currency ? Currency::fromGatewayMinor((int) $data['amount'], $currency) : null,
            $currency,
            isset($data['id']) ? (string) $data['id'] : null,
            $gatewayStatus,
            isset($data['gateway_response']) ? (string) $data['gateway_response'] : null,
            isset($data['channel']) ? (string) $data['channel'] : null,
            ! empty($data['paid_at']) ? CarbonImmutable::parse($data['paid_at']) : null,
        );
    }

    public function parseWebhook(PaymentGateway $config, Request $request): WebhookEvent
    {
        $raw = $request->getContent();
        $signature = (string) $request->header('x-paystack-signature', '');
        if (! $config->hasSecret() || $signature === '' || ! hash_equals(hash_hmac('sha512', $raw, $config->secret_key), $signature)) {
            throw new InvalidWebhookSignature('Invalid Paystack signature.');
        }
        $payload = json_decode($raw, true);
        $type = (string) ($payload['event'] ?? 'unknown');
        $data = (array) ($payload['data'] ?? []);
        $key = isset($data['id']) ? "{$type}:{$data['id']}:".($data['status'] ?? '') : 'sha256:'.hash('sha256', $raw);

        if (str_starts_with($type, 'refund.')) {
            return new WebhookEvent($key, $type,
                paymentReference: $data['transaction_reference'] ?? ($data['transaction']['reference'] ?? null),
                refundId: isset($data['id']) ? (string) $data['id'] : null);
        }

        return new WebhookEvent($key, $type, paymentReference: isset($data['reference']) ? (string) $data['reference'] : null);
    }

    public function refund(PaymentGateway $config, Payment $payment, Refund $refund, int $amountCents): RefundResult
    {
        $response = $this->send(fn () => $this->http($config)->post('/refund', [
            'transaction' => $payment->gateway_transaction_id ?? $payment->reference,
            'amount' => $amountCents, // Paystack currencies all have a 1/100 subunit
            'merchant_note' => "Refund {$refund->reference}",
        ]));

        return $this->refundResult((array) $response->json('data'));
    }

    public function refundStatus(PaymentGateway $config, Refund $refund): RefundResult
    {
        $response = $this->send(fn () => $this->http($config)->get('/refund/'.rawurlencode((string) $refund->gateway_refund_id)));

        return $this->refundResult((array) $response->json('data'));
    }

    private function refundResult(array $data): RefundResult
    {
        $gatewayStatus = (string) ($data['status'] ?? '');

        return new RefundResult(
            match ($gatewayStatus) {
                'processed' => RefundResult::SUCCEEDED,
                'failed' => RefundResult::FAILED,
                default => RefundResult::PROCESSING, // pending, processing, needs-attention
            },
            isset($data['id']) ? (string) $data['id'] : null,
            $gatewayStatus,
        );
    }
}
