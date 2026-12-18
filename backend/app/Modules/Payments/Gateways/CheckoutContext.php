<?php

namespace App\Modules\Payments\Gateways;

final class CheckoutContext
{
    public function __construct(
        public readonly string $email,
        public readonly string $customerName,
        public readonly string $description,
        public readonly string $returnUrl,
        public readonly string $cancelUrl,
        public readonly string $agencyName,
        public readonly string $bookingReference,
    ) {}
}
