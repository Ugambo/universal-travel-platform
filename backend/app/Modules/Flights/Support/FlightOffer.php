<?php

namespace App\Modules\Flights\Support;

/** A fare as the provider returned it. Amounts are exact decimal strings in the provider's currency. */
final class FlightOffer
{
    /**
     * @param  list<array{origin: string, destination: string, departing_at: ?string, arriving_at: ?string, duration: ?string, stops: int, segments: list<array>}>  $slices
     */
    public function __construct(
        public readonly string $id,
        public readonly string $provider,
        public readonly string $totalAmount,
        public readonly string $currency,
        public readonly ?string $airline,
        public readonly ?string $airlineCode,
        public readonly array $slices,
        public readonly ?string $cabinClass,
        public readonly ?string $expiresAt,
        public readonly bool $live,
        public readonly ?bool $refundable = null,
        public readonly ?bool $changeable = null,
        public readonly ?string $baseAmount = null,
        public readonly ?string $taxAmount = null,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id, 'provider' => $this->provider, 'total_amount' => $this->totalAmount, 'currency' => $this->currency,
            'base_amount' => $this->baseAmount, 'tax_amount' => $this->taxAmount,
            'airline' => $this->airline, 'airline_code' => $this->airlineCode, 'cabin_class' => $this->cabinClass,
            'slices' => $this->slices, 'expires_at' => $this->expiresAt, 'live' => $this->live,
            'refundable' => $this->refundable, 'changeable' => $this->changeable,
        ];
    }
}
