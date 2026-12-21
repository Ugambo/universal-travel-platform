<?php

namespace Tests\Feature\Performance;

use App\Modules\Bookings\Models\Booking;
use App\Support\Query\LocalTimeCounts;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocalTimeCountsTest extends TestCase
{
    private function booking(int $agencyId, string $reference, string $createdUtc): void
    {
        $customer = DB::table('customers')->insertGetId(['agency_id' => $agencyId, 'reference' => "CU-{$reference}", 'first_name' => 'A', 'last_name' => 'B', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bookings')->insert(['agency_id' => $agencyId, 'reference' => $reference, 'customer_id' => $customer, 'service_key' => 'packages', 'currency' => 'USD',
            'contact_name' => 'A B', 'contact_email' => 'a@example.com', 'created_at' => $createdUtc, 'updated_at' => $createdUtc]);
    }

    public function test_rows_are_counted_per_local_day_in_sql_and_stay_tenant_scoped(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $other = $this->createAgency('beta-tours');
        // Asia/Kolkata is UTC+05:30: 18:29 UTC is still 23:59 on the 1st, 18:30 UTC is the 2nd.
        $this->booking($agency->id, 'BK-1', '2026-03-01 18:29:00');
        $this->booking($agency->id, 'BK-2', '2026-03-01 18:30:00');
        $this->booking($agency->id, 'BK-3', '2026-03-01 18:44:59');
        $this->booking($agency->id, 'BK-4', '2026-02-28 18:30:00'); // 00:00 on the 1st
        $this->booking($other->id, 'BK-9', '2026-03-01 12:00:00'); // another agency: not counted

        $counts = $this->tenant()->runAs($agency, fn () => LocalTimeCounts::count(Booking::query(), 'created_at', 'Asia/Kolkata', fn ($at) => $at->toDateString()));
        ksort($counts);

        $this->assertSame(['2026-03-01' => 2, '2026-03-02' => 2], $counts);
        $utc = $this->tenant()->runAs($agency, fn () => LocalTimeCounts::count(Booking::query(), 'created_at', 'UTC', fn ($at) => $at->toDateString()));
        ksort($utc);
        $this->assertSame(['2026-02-28' => 1, '2026-03-01' => 3], $utc);
    }
}
