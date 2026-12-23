<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Platform\Support\PlatformSettingCache;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every list endpoint (each GET route without a path parameter) is called with one record
 * of every kind, then with four. The number of SQL queries must not change: a list that
 * runs a query per row (N+1) fails here, even if nobody wrote a test for that list.
 * Every endpoint also has to stay under a fixed query ceiling.
 */
class QueryBudgetTest extends TestCase
{
    /** No list may need more queries than this, whatever the data. */
    private const CEILING = 40;

    /** Not lists, or not callable without input: covered elsewhere (the profile picture by ProfileTest). */
    private const SKIP = ['api/v1/tls/ask', 'api/v1/health/details', 'api/v1/flights/availability', 'api/v1/agency/flights/search', 'sanctum/csrf-cookie', 'up', '/', 'api/v1/auth/avatar'];

    /** Query strings for lists that need a search term. */
    private const QUERY = ['api/v1/airports' => '?q=lon', 'api/v1/agency/airports' => '?q=lon'];

    private User $owner;

    private User $admin;

    private User $customer;

    private int $portalCustomerId;

    private function insert(string $table, array $row): int
    {
        foreach (['created_at', 'updated_at'] as $column) {
            if (! array_key_exists($column, $row) && Schema::hasColumn($table, $column)) {
                $row[$column] = now();
            }
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    /** One record of every kind (with child rows) for the agency; $n keeps references unique. */
    private function batch(Agency $agency, int $n): void
    {
        $a = $agency->id;
        $usd = ['currency' => 'USD'];
        $destination = $this->insert('destinations', ['agency_id' => $a, 'name' => "Place {$n}", 'slug' => "place-{$n}", 'country_code' => 'AE', 'scope' => 'international', 'status' => 'published']);
        $category = $this->insert('package_categories', ['agency_id' => $a, 'name' => "Kind {$n}", 'slug' => "kind-{$n}"]);
        $package = $this->insert('tour_packages', ['agency_id' => $a, 'destination_id' => $destination, 'category_id' => $category, 'title' => "Trip {$n}", 'slug' => "trip-{$n}",
            'price' => '900.00', 'duration_days' => 4, 'status' => 'published'] + $usd);
        foreach ([1, 2] as $i) {
            $this->insert('package_prices', ['agency_id' => $a, 'package_id' => $package, 'price_type' => 'adult', 'label' => "Price {$i}", 'amount' => '900.00', 'sort_order' => $i]);
            $this->insert('package_itinerary_days', ['agency_id' => $a, 'package_id' => $package, 'day_number' => $i, 'title' => "Day {$i}", 'sort_order' => $i]);
        }
        $hotel = $this->insert('hotels', ['agency_id' => $a, 'name' => "Hotel {$n}", 'slug' => "hotel-{$n}", 'city' => 'Dubai', 'country_code' => 'AE', 'status' => 'published'] + $usd);
        $this->insert('hotel_rooms', ['agency_id' => $a, 'hotel_id' => $hotel, 'name' => 'Double', 'price_per_night' => '120.00']);
        $this->insert('hotel_rooms', ['agency_id' => $a, 'hotel_id' => $hotel, 'name' => 'Suite', 'price_per_night' => '220.00']);
        $this->insert('visa_services', ['agency_id' => $a, 'country_code' => 'AE', 'visa_category' => 'tourist', 'name' => "Visa {$n}", 'slug' => "visa-{$n}", 'status' => 'published'] + $usd);
        $this->insert('insurance_plans', ['agency_id' => $a, 'name' => "Cover {$n}", 'slug' => "cover-{$n}", 'insurer_name' => 'Insurer', 'status' => 'published'] + $usd);
        $this->insert('contact_enquiries', ['agency_id' => $a, 'reference' => "EQ-P{$n}", 'name' => 'Ada', 'email' => "ada{$n}@example.com", 'message' => 'Hello']);

        $customer = $this->insert('customers', ['agency_id' => $a, 'reference' => "CU-P{$n}", 'first_name' => 'Ada', 'last_name' => "Lovelace {$n}", 'email' => "ada{$n}@example.com"]);
        $this->insert('travellers', ['agency_id' => $a, 'customer_id' => $customer, 'first_name' => 'Kid', 'last_name' => "Lovelace {$n}"]);

        // One booking for a CRM customer, one for the signed-in portal customer.
        foreach (['A' => $customer, 'P' => $this->portalCustomerId] as $suffix => $owner) {
            $booking = $this->insert('bookings', ['agency_id' => $a, 'reference' => "BK-{$suffix}{$n}", 'customer_id' => $owner, 'package_id' => $package, 'package_title' => "Trip {$n}",
                'service_key' => 'packages', 'status' => 'quotation_sent', 'total' => '900.00', 'assigned_to' => $this->owner->id, 'contact_name' => 'Ada', 'contact_email' => "ada{$n}@example.com"] + $usd);
            foreach ([1, 2] as $i) {
                $this->insert('booking_travellers', ['agency_id' => $a, 'booking_id' => $booking, 'first_name' => "T{$i}", 'last_name' => 'Lovelace', 'is_lead' => $i === 1]);
            }
            $this->insert('booking_status_history', ['agency_id' => $a, 'booking_id' => $booking, 'to_status' => 'enquiry', 'actor_type' => 'customer', 'created_at' => now()]);
            $this->insert('booking_status_history', ['agency_id' => $a, 'booking_id' => $booking, 'from_status' => 'enquiry', 'to_status' => 'quoted', 'actor_type' => 'staff', 'changed_by' => $this->owner->id, 'created_at' => now()]);
            $quotation = $this->insert('quotations', ['agency_id' => $a, 'booking_id' => $booking, 'reference' => "QT-{$suffix}{$n}", 'version' => 1, 'status' => 'sent', 'created_by' => $this->owner->id] + $usd);
            $this->insert('quotation_items', ['agency_id' => $a, 'quotation_id' => $quotation, 'description' => 'Package', 'unit_price' => '900.00', 'amount' => '900.00']);
            $payment = $this->insert('payments', ['agency_id' => $a, 'booking_id' => $booking, 'reference' => "PAY-{$suffix}{$n}", 'gateway' => 'manual', 'purpose' => 'full', 'amount' => '100.00',
                'status' => 'succeeded', 'actor_type' => 'staff', 'initiated_by' => $this->owner->id, 'customer_id' => $owner, 'paid_at' => now()] + $usd);
            $this->insert('refunds', ['agency_id' => $a, 'booking_id' => $booking, 'payment_id' => $payment, 'reference' => "RF-{$suffix}{$n}", 'amount' => '10.00', 'status' => 'requested',
                'reason' => 'Test', 'requested_via' => 'staff', 'requested_by' => $this->owner->id] + $usd);
            $application = $this->insert('visa_applications', ['agency_id' => $a, 'reference' => "VA-{$suffix}{$n}", 'customer_id' => $owner, 'service_snapshot' => '{}', 'destination_country' => 'AE',
                'visa_category' => 'tourist', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => "ada{$n}@example.com", 'date_of_birth' => '1990-01-01', 'nationality' => 'NG',
                'passport_number' => encrypt('A1234567'), 'passport_expiry' => '2030-01-01', 'assigned_to' => $this->owner->id,
                'user_id' => $suffix === 'P' ? $this->customer->id : null]);
            $this->insert('visa_application_documents', ['agency_id' => $a, 'visa_application_id' => $application, 'original_name' => 'p.pdf', 'disk' => 'local', 'path' => "x/{$suffix}{$n}.pdf",
                'mime_type' => 'application/pdf', 'size' => 10, 'uploaded_by_type' => 'staff']);
            $this->insert('visa_application_status_history', ['agency_id' => $a, 'visa_application_id' => $application, 'to_status' => 'submitted', 'actor_type' => 'customer', 'created_at' => now()]);
        }

        $ticket = $this->insert('support_tickets', ['agency_id' => $a, 'reference' => "SR-P{$n}", 'subject' => 'Help', 'category' => 'other', 'opened_by' => $this->owner->id, 'last_reply_by' => $this->admin->id]);
        $this->insert('support_messages', ['agency_id' => $a, 'support_ticket_id' => $ticket, 'author_id' => $this->owner->id, 'author_type' => 'staff', 'body' => 'Question', 'created_at' => now()]);
        $this->insert('support_messages', ['agency_id' => $a, 'support_ticket_id' => $ticket, 'author_id' => $this->admin->id, 'author_type' => 'platform', 'body' => 'Answer', 'created_at' => now()]);
        $this->insert('audit_logs', ['agency_id' => $a, 'user_id' => $this->owner->id, 'action' => 'perf.test', 'created_at' => now()]);
        $this->insert('audit_logs', ['agency_id' => null, 'user_id' => $this->admin->id, 'action' => 'perf.platform', 'created_at' => now()]);

        // A staff member, and another agency (with its owner, subscription and domain) for the platform lists.
        $this->staffWithRole($agency, 'content_manager', "staff{$n}@perf.test");
        $this->createAgency("other-agency-{$n}");
    }

    /** @return array<string, array{int, int}> route => [queries with 1 record, queries with 4] */
    private function measure(Agency $agency): array
    {
        $routes = [];
        foreach (Router::getRoutes() as $route) {
            $uri = $route->uri();
            if (in_array('GET', $route->methods(), true) && ! str_contains($uri, '{') && ! in_array($uri, self::SKIP, true)) {
                $routes[] = $uri;
            }
        }

        $counts = [];
        $run = function (string $uri) use ($agency): array {
            $this->flushHeaders();
            $this->app['auth']->forgetGuards();
            $query = self::QUERY[$uri] ?? '';
            $path = '/'.$uri.$query;
            $site = str_starts_with($uri, 'api/v1/')
                ? $this->onAgency($agency, substr($uri, 7).$query)
                : 'http://'.$this->hostOf($agency).'/'.$uri.$query; // robots.txt, sitemap.xml
            $request = match (true) {
                str_starts_with($uri, 'api/v1/agency/') => fn () => $this->asStaffOf($this->owner, $agency)->getJson($path),
                str_starts_with($uri, 'api/v1/admin/') => fn () => $this->actingAs($this->admin)->getJson($path),
                $uri === 'api/v1/auth/two-factor' => fn () => $this->actingAs($this->owner)->getJson($path),
                str_starts_with($uri, 'api/v1/customer/'), $uri === 'api/v1/auth/me' => fn () => $this->actingAs($this->customer)->getJson($site),
                default => fn () => $this->getJson($site),
            };
            $request(); // warm-up: caches filled on first use are not part of the budget
            // Per-request caches start empty, as in production. (Not every scoped instance:
            // the test client keeps controllers, which hold the request's TenantContext.)
            $this->app->forgetInstance(PlatformSettingCache::class);
            $this->app->forgetInstance(AccessControl::class);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $status = $request()->status();
            $queries = count(DB::getQueryLog());
            if (getenv('QUERY_BUDGET_DUMP') === $uri) {
                fwrite(STDERR, "\n".implode("\n", array_column(DB::getQueryLog(), 'query'))."\n");
            }
            DB::disableQueryLog();

            return [$status, $queries];
        };

        $this->batch($agency, 1);
        foreach ($routes as $uri) {
            $counts[$uri] = [$run($uri)];
        }
        foreach ([2, 3, 4] as $n) {
            $this->batch($agency, $n);
        }
        foreach ($routes as $uri) {
            $counts[$uri][] = $run($uri);
        }

        return $counts;
    }

    public function test_list_endpoints_run_a_fixed_number_of_queries(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $agency = $this->createAgency('perf-travel');
        $this->owner = $this->ownerOf($agency);
        $this->admin = $this->platformAdmin();
        $this->customer = $this->registerCustomer($agency);
        $this->portalCustomerId = (int) DB::table('customers')->where('user_id', $this->customer->id)->value('id');
        foreach (array_keys(ServiceCatalog::all()) as $service) {
            DB::table('agency_modules')->updateOrInsert(['agency_id' => $agency->id, 'service_key' => $service], ['enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        $problems = [];
        $report = [];
        foreach ($this->measure($agency) as $uri => [[$status1, $one], [$status4, $four]]) {
            $report[] = sprintf('%-48s %3d %3d', $uri, $one, $four);
            if ($status1 !== 200 || $status4 !== 200) {
                $problems[] = "{$uri}: status {$status1}/{$status4}";
            } elseif ($four !== $one) {
                $problems[] = "{$uri}: {$one} queries with one record, {$four} with four (a query per row)";
            } elseif ($four > self::CEILING) {
                $problems[] = "{$uri}: {$four} queries (ceiling ".self::CEILING.')';
            }
        }

        if (getenv('QUERY_BUDGET_REPORT')) {
            fwrite(STDERR, "\n".implode("\n", $report)."\n");
        }
        $this->assertSame([], $problems);
        $this->assertGreaterThanOrEqual(55, count($report));
    }

    private function registerCustomer(Agency $agency): User
    {
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $user = User::query()->where('agency_id', $agency->id)->where('email', 'amina@example.com')->firstOrFail();
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $user->refresh();
    }
}
