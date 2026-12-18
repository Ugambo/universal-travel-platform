<?php

namespace App\Modules\Payments\Gateways;

final class CheckoutSession
{
    public function __construct(public readonly string $url, public readonly ?string $sessionId = null) {}
}
