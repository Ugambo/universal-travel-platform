<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * External hotel inventory. No adapter implements this yet: hotels come from
 * the agency's own listings. An adapter registered for the "hotels" category
 * in IntegrationRegistry must return live rates from the provider and never
 * fabricate availability; reservations stay with staff until a booking flow
 * with provider confirmation exists.
 */
interface HotelProvider extends IntegrationProvider
{
    /**
     * @param  array{destination: string, check_in: string, check_out: string, rooms: int, adults: int, children: int}  $criteria
     * @return list<array{id: string, hotel_name: string, room_name: string, board_basis: ?string, currency: string, total_amount: string, refundable: ?bool, expires_at: ?string}>
     */
    public function search(IntegrationConnection $connection, array $criteria): array;
}
