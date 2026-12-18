<?php

namespace App\Modules\Payments\Gateways;

final class RefundResult
{
    public const SUCCEEDED = 'succeeded';

    public const PROCESSING = 'processing';

    public const FAILED = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly ?string $refundId = null,
        public readonly ?string $gatewayStatus = null,
        public readonly ?string $message = null,
    ) {}
}
