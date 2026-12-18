<?php

namespace App\Modules\Payments\Gateways;

/** What a verified webhook concerns. The body itself is never trusted: the payment is re-verified through the API. */
final class WebhookEvent
{
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly ?string $paymentReference = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $refundId = null,
    ) {}
}
