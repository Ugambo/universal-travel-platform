<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * An insurer or insurance aggregator API. No adapter implements this yet:
 * quotes come from the agency's own plans. An adapter must return the
 * insurer's real quote and never report a policy as issued before the
 * insurer has confirmed it and returned a policy number.
 */
interface InsuranceProvider extends IntegrationProvider
{
    /**
     * @param  array{destination: string, region: ?string, start_date: string, end_date: string, traveller_ages: list<int>}  $criteria
     * @return list<array{id: string, plan_name: string, insurer_name: string, currency: string, total_amount: string, benefits: list<array{label: string, limit: string}>, expires_at: ?string}>
     */
    public function quote(IntegrationConnection $connection, array $criteria): array;
}
