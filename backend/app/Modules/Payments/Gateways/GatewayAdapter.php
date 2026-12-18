<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Models\Refund;
use Illuminate\Http\Request;

/**
 * One payment provider. Every method talks to the provider's API with the
 * agency's own secret key; nothing here ever reports success on its own.
 */
interface GatewayAdapter
{
    public function key(): string;

    public function label(): string;

    /** Currencies this adapter can charge in. Null = any currency the account supports. */
    public function currencies(): ?array;

    /** Whether the secret is shaped like a key for the chosen mode (e.g. sk_test_ for test). */
    public function secretMatchesMode(string $secret, string $mode): bool;

    /** Calls a harmless authenticated endpoint to check the credentials. */
    public function checkCredentials(PaymentGateway $config): CredentialCheck;

    /** Creates a hosted checkout and returns where to send the customer. */
    public function initialize(PaymentGateway $config, Payment $payment, CheckoutContext $context): CheckoutSession;

    /** Asks the provider for the current state of the transaction. */
    public function verify(PaymentGateway $config, Payment $payment): VerificationResult;

    /** Verifies the signature of a webhook and extracts what it concerns. Throws InvalidWebhookSignature. */
    public function parseWebhook(PaymentGateway $config, Request $request): WebhookEvent;

    /** @param  int  $amountCents  amount in our 2-decimal cents; adapters convert to their own unit */
    public function refund(PaymentGateway $config, Payment $payment, Refund $refund, int $amountCents): RefundResult;

    public function refundStatus(PaymentGateway $config, Refund $refund): RefundResult;
}
