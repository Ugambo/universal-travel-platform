<?php

namespace App\Modules\Payments\Gateways;

use Carbon\CarbonImmutable;

/** The provider's answer about one transaction, normalised. */
final class VerificationResult
{
    public const SUCCEEDED = 'succeeded';

    public const PROCESSING = 'processing';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public function __construct(
        public readonly string $status,
        public readonly ?int $amountMinor = null,
        public readonly ?string $currency = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $gatewayStatus = null,
        public readonly ?string $message = null,
        public readonly ?string $channel = null,
        public readonly ?CarbonImmutable $paidAt = null,
    ) {}
}
