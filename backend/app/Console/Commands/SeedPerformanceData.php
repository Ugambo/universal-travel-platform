<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Platform\Services\InstallationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fills a dedicated performance database with synthetic volume: one large agency and
 * several smaller ones, with customers, bookings and their history, payments,
 * quotations, enquiries, visa applications and audit entries. Used to review query
 * plans and to load-test (docs/performance.md).
 *
 * It refuses to run in production or against a database whose name does not end in
 * "_perf", so it cannot add synthetic records to real data. All names and addresses
 * are visibly synthetic ("Perf Agency 01", *.test).
 */
class SeedPerformanceData extends Command
{
    protected $signature = 'perf:seed {--bookings=50000 : Bookings for the largest agency} {--agencies=10 : Number of agencies (the others get a tenth of the volume)}';

    protected $description = 'Fill a *_perf database with synthetic volume for query-plan review and load tests.';

    private const SERVICES = ['packages', 'hotels', 'visa', 'flights', 'travel_insurance'];

    private const STATUSES = ['enquiry', 'quotation_sent', 'awaiting_payment', 'paid', 'confirmed', 'completed', 'cancelled'];

    public function handle(AgencyRegistrationService $registration, InstallationService $installation): int
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (app()->isProduction() || ! str_ends_with($database, '_perf')) {
            $this->error("Refusing to run: perf:seed only writes to a database named *_perf outside production (current: {$database}).");

            return self::FAILURE;
        }

        $credentials = [];
        if (! $installation->isInstalled()) {
            $password = Str::password(20);
            $installation->install(['app_name' => 'Performance test platform', 'timezone' => 'UTC', 'admin_name' => 'Perf Admin',
                'admin_email' => 'admin@perf.test', 'admin_password' => $password]);
            $credentials[] = ['admin@perf.test', $password, 'platform'];
        }

        mt_srand(2026);
        $count = max(1, (int) $this->option('agencies'));
        $largest = max(100, (int) $this->option('bookings'));
        for ($n = 1; $n <= $count; $n++) {
            $slug = sprintf('perf-agency-%02d', $n);
            if (Agency::query()->where('slug', $slug)->exists()) {
                $this->line("{$slug} exists, skipped");

                continue;
            }
            $password = Str::password(20);
            $agency = $registration->register(
                ['slug' => $slug, 'name' => sprintf('Perf Agency %02d', $n), 'default_currency' => 'USD', 'timezone' => 'UTC', 'country_code' => 'GB', 'email' => "info@{$slug}.test"],
                ['name' => "Owner {$n}", 'email' => "owner@{$slug}.test", 'password' => $password],
                ['status' => Agency::STATUS_ACTIVE],
            );
            $credentials[] = ["owner@{$slug}.test", $password, $slug];
            $volume = $n === 1 ? $largest : intdiv($largest, 10);
            $started = microtime(true);
            $this->fill($agency, $volume);
            $this->line(sprintf('%s: %d bookings in %.1fs', $slug, $volume, microtime(true) - $started));
        }

        if ($credentials) {
            $this->newLine();
            $this->table(['Sign-in', 'Password', 'For'], $credentials);
        }

        return self::SUCCESS;
    }

    private function fill(Agency $agency, int $bookings): void
    {
        $a = $agency->getKey();
        $now = now();
        $owner = User::query()->where('email', "owner@{$agency->slug}.test")->value('id');
        foreach (ServiceCatalog::keys() as $service) {
            DB::table('agency_modules')->updateOrInsert(['agency_id' => $a, 'service_key' => $service], ['enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $destinations = $this->bulk('destinations', 30, fn ($i) => ['agency_id' => $a, 'name' => "Destination {$i}", 'slug' => "destination-{$i}",
            'country_code' => 'AE', 'scope' => 'international', 'status' => 'published', 'created_at' => $now, 'updated_at' => $now]);
        $categories = $this->bulk('package_categories', 8, fn ($i) => ['agency_id' => $a, 'name' => "Category {$i}", 'slug' => "category-{$i}", 'created_at' => $now, 'updated_at' => $now]);
        $packages = $this->bulk('tour_packages', 300, fn ($i) => ['agency_id' => $a, 'destination_id' => $destinations[array_rand($destinations)], 'category_id' => $categories[array_rand($categories)],
            'title' => "Package {$i}", 'slug' => "package-{$i}", 'currency' => 'USD', 'price' => mt_rand(300, 5000).'.00', 'duration_days' => mt_rand(2, 14),
            'status' => $i % 10 === 0 ? 'draft' : 'published', 'is_featured' => $i % 25 === 0, 'created_at' => $now, 'updated_at' => $now]);

        $customerCount = max(10, intdiv($bookings * 2, 5));
        $customers = $this->bulk('customers', $customerCount, fn ($i) => ['agency_id' => $a, 'reference' => sprintf('CU-%06d', $i), 'first_name' => 'Customer',
            'last_name' => "Number {$i}", 'email' => "customer{$i}@{$agency->slug}.test", 'created_at' => $this->past(), 'updated_at' => $now]);

        $bookingIds = $this->bulk('bookings', $bookings, function ($i) use ($a, $customers, $packages, $owner) {
            $created = $this->past();
            $status = self::STATUSES[mt_rand(0, count(self::STATUSES) - 1)];
            $total = mt_rand(300, 8000).'.00';

            return ['agency_id' => $a, 'reference' => sprintf('BK-%07d', $i), 'customer_id' => $customers[array_rand($customers)],
                'package_id' => mt_rand(0, 2) ? $packages[array_rand($packages)] : null, 'service_key' => self::SERVICES[mt_rand(0, 4)], 'status' => $status,
                'payment_status' => in_array($status, ['paid', 'confirmed', 'completed'], true) ? 'paid' : 'unpaid', 'currency' => 'USD', 'total' => $total, 'subtotal' => $total,
                'contact_name' => "Customer {$i}", 'contact_email' => "contact{$i}@example.test", 'assigned_to' => mt_rand(0, 1) ? $owner : null,
                'travel_date' => $created->copy()->addDays(mt_rand(10, 120))->toDateString(), 'created_at' => $created, 'updated_at' => $created];
        });

        $this->bulk('booking_status_history', $bookings, fn ($i) => ['agency_id' => $a, 'booking_id' => $bookingIds[$i - 1], 'to_status' => 'enquiry', 'actor_type' => 'customer', 'created_at' => $now]);
        $this->bulk('booking_travellers', $bookings, fn ($i) => ['agency_id' => $a, 'booking_id' => $bookingIds[$i - 1], 'first_name' => 'Traveller', 'last_name' => "Number {$i}", 'is_lead' => true,
            'created_at' => $now, 'updated_at' => $now]);
        $paid = (int) ($bookings * 0.6);
        $this->bulk('payments', $paid, function ($i) use ($a, $bookingIds, $owner) {
            $at = $this->past();

            return ['agency_id' => $a, 'booking_id' => $bookingIds[$i - 1], 'reference' => sprintf('PAY-%s-%07d', strtoupper(substr(md5((string) $a), 0, 4)), $i), 'gateway' => 'manual', 'mode' => 'live',
                'purpose' => 'full', 'currency' => 'USD', 'amount' => mt_rand(100, 5000).'.00', 'status' => 'succeeded', 'actor_type' => 'staff', 'initiated_by' => $owner,
                'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at];
        });
        $this->bulk('quotations', (int) ($bookings * 0.4), fn ($i) => ['agency_id' => $a, 'booking_id' => $bookingIds[$i - 1], 'reference' => sprintf('QT-%07d', $i), 'version' => 1,
            'status' => 'sent', 'currency' => 'USD', 'created_by' => $owner, 'created_at' => $now, 'updated_at' => $now]);
        $this->bulk('contact_enquiries', intdiv($bookings, 5), fn ($i) => ['agency_id' => $a, 'reference' => sprintf('EQ-%07d', $i), 'name' => "Visitor {$i}",
            'email' => "visitor{$i}@example.test", 'message' => 'Synthetic enquiry for performance testing.', 'status' => mt_rand(0, 3) ? 'closed' : 'new', 'created_at' => $this->past(), 'updated_at' => $now]);
        $passport = encrypt('X0000000'); // synthetic; encrypted like real data
        $this->bulk('visa_applications', intdiv($bookings, 10), fn ($i) => ['agency_id' => $a, 'reference' => sprintf('VA-%07d', $i), 'customer_id' => $customers[array_rand($customers)],
            'service_snapshot' => '{}', 'destination_country' => 'AE', 'visa_category' => 'tourist', 'first_name' => 'Applicant', 'last_name' => "Number {$i}", 'email' => "applicant{$i}@example.test",
            'date_of_birth' => '1990-01-01', 'nationality' => 'NG', 'passport_number' => $passport, 'passport_expiry' => '2030-01-01', 'created_at' => $this->past(), 'updated_at' => $now]);
        $this->bulk('audit_logs', $bookings, fn ($i) => ['agency_id' => $a, 'user_id' => $owner, 'action' => 'booking.updated', 'subject_type' => 'booking',
            'subject_id' => $bookingIds[$i - 1], 'created_at' => $this->past()]);
    }

    /** Inserts $count rows built by $row(1..$count) in chunks; returns their ids in order. */
    private function bulk(string $table, int $count, callable $row): array
    {
        $ids = [];
        for ($start = 1; $start <= $count; $start += 1000) {
            $rows = [];
            for ($i = $start; $i < min($start + 1000, $count + 1); $i++) {
                $rows[] = $row($i);
            }
            DB::table($table)->insert($rows);
            $first = (int) DB::getPdo()->lastInsertId(); // MySQL: id of the first row of the batch
            array_push($ids, ...range($first, $first + count($rows) - 1));
        }

        return $ids;
    }

    private function past(): Carbon
    {
        return now()->subMinutes(mt_rand(0, 60 * 24 * 730));
    }
}
