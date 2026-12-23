<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Platform\Models\PlatformAnnouncement;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Route-level security sweep over the whole API. New routes are checked automatically:
 * a route is either on the explicit public list below, or it must require a session and
 * the guard of its area (agency staff + permission, platform permission, tenant customer).
 */
class RouteSecurityTest extends TestCase
{
    /** Routes reachable without a session. Adding one here is a deliberate, reviewed decision. (health/details has its own bearer token.) */
    private const PUBLIC = [
        'GET api/v1/health', 'GET api/v1/tls/ask', 'GET api/v1/health/details', 'GET api/v1/site', 'GET api/v1/plans', 'GET api/v1/setup/status', 'POST api/v1/setup',
        'POST api/v1/agencies/register', 'POST api/v1/auth/login', 'POST api/v1/auth/two-factor-challenge',
        'POST api/v1/client-errors', 'POST api/v1/auth/register', 'POST api/v1/auth/forgot-password',
        'POST api/v1/auth/reset-password', 'POST api/v1/auth/verify-email', 'POST api/v1/contact', 'POST api/v1/bookings',
        'GET api/v1/destinations', 'GET api/v1/destinations/{slug}', 'GET api/v1/package-categories', 'GET api/v1/packages',
        'GET api/v1/packages/{slug}', 'GET api/v1/airports', 'GET api/v1/flights/availability', 'POST api/v1/flights/search',
        'GET api/v1/hotels', 'GET api/v1/hotels/{slug}', 'GET api/v1/visa', 'GET api/v1/visa/{slug}', 'GET api/v1/insurance-plans',
        'POST api/v1/webhooks/payments/{gateway}/{agency}',
        'GET api/v1/public/page-meta/{path?}',
    ];

    /** Staff routes every active member may call: generic data with no agency secrets. */
    private const STAFF_WITHOUT_PERMISSION = ['GET api/v1/agency/context', 'GET api/v1/agency/services', 'GET api/v1/agency/airports', 'GET api/v1/agency/announcements'];

    /** @return array<string, Route> keyed "METHOD uri" (HEAD folded into GET) */
    private function routes(): array
    {
        $out = [];
        foreach (Router::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out["{$method} {$route->uri()}"] = $route;
            }
        }
        ksort($out);

        return $out;
    }

    private function has(Route $route, string $needle): bool
    {
        foreach (app('router')->gatherRouteMiddleware($route) as $m) {
            if (is_string($m) && str_contains($m, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** Fills each placeholder with 1, or, where the route only accepts listed words (whereIn), with the first of them. */
    private function url(Route $route): string
    {
        return '/'.preg_replace_callback('/\{([^}?]+)\??\}/', function (array $m) use ($route) {
            $pattern = $route->wheres[$m[1]] ?? null;
            if ($pattern === null || preg_match('/^(?:'.$pattern.')$/', '1')) {
                return '1';
            }

            return explode('|', $pattern)[0];
        }, $route->uri());
    }

    public function test_every_route_is_either_deliberately_public_or_guarded_for_its_area(): void
    {
        $routes = $this->routes();
        $this->assertGreaterThan(200, count($routes));
        $problems = [];

        foreach ($routes as $key => $route) {
            $uri = $route->uri();
            $authenticated = $this->has($route, 'Authenticate');
            if (in_array($key, self::PUBLIC, true)) {
                if ($authenticated) {
                    $problems[] = "{$key}: listed as public but requires a session (update the list)";
                }
                if (! str_starts_with($key, 'GET') && ! $this->has($route, 'throttle:') && ! $this->has($route, 'ThrottleRequests')) {
                    $problems[] = "{$key}: public write without its own rate limit";
                }

                continue;
            }
            if (! $authenticated) {
                $problems[] = "{$key}: no session required and not on the public list";
            }
            if (str_starts_with($uri, 'api/v1/agency/')) {
                if (! $this->has($route, 'agency.staff') && ! $this->has($route, 'AuthorizeAgencyStaff')) {
                    $problems[] = "{$key}: agency route without the staff membership check";
                }
                if (! $this->has($route, 'agency.can') && ! $this->has($route, 'RequireAgencyPermission') && ! in_array($key, self::STAFF_WITHOUT_PERMISSION, true)) {
                    $problems[] = "{$key}: agency route without a permission";
                }
            } elseif (str_starts_with($uri, 'api/v1/admin/')) {
                if (! $this->has($route, 'platform.can') && ! $this->has($route, 'RequirePlatformPermission')) {
                    $problems[] = "{$key}: platform route without a platform permission";
                }
            } elseif (str_starts_with($uri, 'api/v1/customer/')) {
                if (! $this->has($route, 'tenant.customer') && ! $this->has($route, 'AuthorizeTenantCustomer')) {
                    $problems[] = "{$key}: customer route without the tenant customer check";
                }
            } elseif (! str_starts_with($uri, 'api/v1/auth/')) {
                $problems[] = "{$key}: authenticated route outside a known area";
            }
        }

        $this->assertSame([], $problems);
        foreach (self::PUBLIC as $key) {
            $this->assertArrayHasKey($key, $routes, "{$key} is on the public list but no longer exists");
        }
    }

    public function test_every_protected_route_refuses_the_wrong_kind_of_account(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);
        $customer = $this->customerOf($agency);
        $admin = $this->platformAdmin();
        $failures = [];

        foreach ($this->routes() as $key => $route) {
            if (in_array($key, self::PUBLIC, true)) {
                continue;
            }
            [$method] = explode(' ', $key);
            $path = $this->url($route);
            $area = match (true) {
                str_starts_with($route->uri(), 'api/v1/agency/') => 'agency',
                str_starts_with($route->uri(), 'api/v1/admin/') => 'admin',
                str_starts_with($route->uri(), 'api/v1/customer/') => 'customer',
                default => 'auth',
            };

            $expect = function (string $who, int $status, $response) use (&$failures, $key) {
                if ($response->status() !== $status) {
                    $failures[] = "{$key} as {$who}: expected {$status}, got {$response->status()}";
                }
            };

            $this->reset();
            $expect('guest', 401, $this->json($method, $path));
            if ($area === 'auth') {
                continue;
            }

            // Agency staff on the central host, naming their own agency.
            if ($area !== 'agency') {
                $this->reset();
                $expect('agency owner', 403, $this->actingAs($owner)->withHeader('X-Agency-Id', $agency->uuid)->json($method, $area === 'customer' ? $this->onAgency($agency, substr($path, 8)) : $path));
            }
            // A verified customer on their own agency's domain.
            if ($area !== 'customer') {
                $this->reset();
                $expect('customer', 403, $this->actingAs($customer)->json($method, $this->onAgency($agency, substr($path, 8))));
            }
            // A platform administrator without a membership.
            if ($area !== 'admin') {
                $this->reset();
                $target = $area === 'customer' ? $this->onAgency($agency, substr($path, 8)) : $path;
                $expect('platform admin', 403, $this->actingAs($admin)->withHeader('X-Agency-Id', $agency->uuid)->json($method, $target));
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_missing_permission_gives_the_same_answer_for_existing_and_unknown_ids(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $customer = $this->tenant()->runAs($agency, fn () => Customer::factory()->create());
        $editor = $this->staffWithRole($agency, 'content_manager');

        $this->asStaffOf($editor, $agency)->getJson("/api/v1/agency/customers/{$customer->id}")->assertForbidden();
        $this->asStaffOf($editor, $agency)->getJson('/api/v1/agency/customers/999999')->assertForbidden();

        $notice = PlatformAnnouncement::query()->create(['title' => 'Draft', 'body' => 'Text', 'level' => 'info']);
        $this->reset();
        $support = $this->platformAdmin('platform_support');
        $this->actingAs($support)->deleteJson("/api/v1/admin/announcements/{$notice->id}")->assertForbidden();
        $this->actingAs($support)->deleteJson('/api/v1/admin/announcements/999999')->assertForbidden();
        $this->assertNotNull($notice->fresh());
    }

    private function reset(): void
    {
        $this->flushHeaders();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function customerOf(Agency $agency): User
    {
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->reset();
        $user = User::query()->where('agency_id', $agency->id)->where('email', 'amina@example.com')->firstOrFail();
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $this->reset();

        return $user->refresh();
    }
}
