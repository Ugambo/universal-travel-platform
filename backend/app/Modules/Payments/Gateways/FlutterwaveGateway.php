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
 * Flutterwave Standard, API v3 (https://developer.flutterwave.com/docs).
 * Amounts are sent in major units. Webhooks carry the "secret hash" set in the
 * Flutterwave dashboard in the verif-hash header.
 */
class FlutterwaveGateway extends AbstractGateway
{
    public function key(): string
    {
        return 'flutterwave';
    }

    public function label(): string
    {
        return 'Flutterwave';
    }

    public function currencies(): ?array
    {
        return ['NGN', 'GHS', 'KES', 'ZAR', 'UGX', 'TZS', 'RWF', 'XAF', 'XOF', 'USD', 'GBP', 'EUR'];
    }

    public function secretMatchesMode(string $secret, string $mode): bool
    {
        return $mode === 'live'
            ? str_starts_with($secret, 'FLWSECK-') && ! str_contains($secret, '_TEST')
            : str_starts_with($secret, 'FLWSECK_TEST-');
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.flutterwave.base_url', 'https://api.flutterwave.com'), '/');
    }

    protected function errorMessage(Response $response): ?string
    {
        return $response->json('message');
    }

    public function checkCredentials(PaymentGateway $config): CredentialCheck
    {
        return $this->checkWith(fn () => $this->http($config)->get('/v3/balances'));
    }

    public function initialize(PaymentGateway $config, Payment $payment, CheckoutContext $context): CheckoutSession
    {
        $response = $this->send(fn () => $this->http($config)->post('/v3/payments', [
            'tx_ref' => $payment->reference,
            'amount' => Money::format(Money::toMinor($payment->amount)),
            'currency' => $payment->currency,
            'redirect_url' => $context->returnUrl,
            'customer' => ['email' => $context->email, 'name' => $context->customerName],
            'customizations' => ['title' => $context->agencyName, 'description' => $context->description],
            'meta' => ['payment_reference' => $payment->reference, 'booking_reference' => $context->bookingReference],
        ]));
        $url = $response->json('data.link');
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ApiException('Flutterwave did not return a checkout link.', 'gateway_error', 502);
        }

        return new CheckoutSession($url);
    }

    public function verify(PaymentGateway $config, Payment $payment): VerificationResult
    {
        $response = $this->send(fn () => $this->http($config)->get('/v3/transactions/verify_by_reference', ['tx_ref' => $payment->reference]), [400, 404]);
        if (! $response->successful() || $response->json('status') !== 'success') {
            return new VerificationResult(VerificationResult::PENDING, message: $response->json('message'));
        }
        $data = (array) $response->json('data');
        $gatewayStatus = strtolower((string) ($data['status'] ?? ''));

        return new VerificationResult(
            match ($gatewayStatus) {
                'successful' => VerificationResult::SUCCEEDED,
                'failed' => VerificationResult::FAILED,
                'cancelled' => VerificationResult::CANCELLED,
                'pending' => VerificationResult::PROCESSING,
                default => VerificationResult::PENDING,
            },
            isset($data['amount']) ? Currency::majorToCents($data['amount']) : null,
            isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            isset($data['id']) ? (string) $data['id'] : null,
            $gatewayStatus,
            isset($data['processor_response']) ? (string) $data['processor_response'] : null,
            isset($data['payment_type']) ? (string) $data['payment_type'] : null,
            ! empty($data['created_at']) ? CarbonImmutable::parse($data['created_at']) : null,
        );
    }

    public function parseWebhook(PaymentGateway $config, Request $request): WebhookEvent
    {
        $hash = (string) $request->header('verif-hash', '');
        if (blank($config->webhook_secret) || $hash === '' || ! hash_equals((string) $config->webhook_secret, $hash)) {
            throw new InvalidWebhookSignature('Invalid Flutterwave webhook hash.');
        }
        $raw = $request->getContent();
        $payload = json_decode($raw, true);
        $type = (string) ($payload['event'] ?? $payload['event.type'] ?? 'unknown');
        $data = (array) ($payload['data'] ?? []);
        $key = isset($data['id']) ? "{$type}:{$data['id']}:".($data['status'] ?? '') : 'sha256:'.hash('sha256', $raw);

        return new WebhookEvent($key, $type,
            paymentReference: isset($data['tx_ref']) ? (string) $data['tx_ref'] : null,
            transactionId: isset($data['id']) ? (string) $data['id'] : null);
    }

    public function refund(PaymentGateway $config, Payment $payment, Refund $refund, int $amountCents): RefundResult
    {
        if (blank($payment->gateway_transaction_id)) {
            throw new ApiException('This payment has no Flutterwave transaction id to refund.', 'refund_not_possible', 409);
        }
        $response = $this->send(fn () => $this->http($config)->post(
            '/v3/transactions/'.rawurlencode($payment->gateway_transaction_id).'/refund',
            ['amount' => Money::format($amountCents)],
        ));

        return $this->refundResult((array) $response->json('data'));
    }

    public function refundStatus(PaymentGateway $config, Refund $refund): RefundResult
    {
        $response = $this->send(fn () => $this->http($config)->get('/v3/refunds/'.rawurlencode((string) $refund->gateway_refund_id)));

        return $this->refundResult((array) $response->json('data'));
    }

    private function refundResult(array $data): RefundResult
    {
        $gatewayStatus = strtolower((string) ($data['status'] ?? ''));

        return new RefundResult(
            match ($gatewayStatus) {
                'completed', 'successful' => RefundResult::SUCCEEDED,
                'failed' => RefundResult::FAILED,
                default => RefundResult::PROCESSING,
            },
            isset($data['id']) ? (string) $data['id'] : null,
            $gatewayStatus,
        );
    }
}
