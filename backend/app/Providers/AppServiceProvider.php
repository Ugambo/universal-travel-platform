<?php

namespace App\Providers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\DnsTxtLookup;
use App\Modules\Agencies\Services\SystemDnsTxtLookup;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(AccessControl::class);
        $this->app->bind(DnsTxtLookup::class, SystemDnsTxtLookup::class);
    }

    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->propagateTenantToQueuedJobs();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by($request->user()?->getKey() ?: $request->ip()));

        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by('auth-ip:'.$request->ip()),
            Limit::perMinute(5)->by('auth-email:'.strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('public-forms', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        // Starting or checking payments calls the gateway's API.
        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->getKey() ?: $request->ip()));
        // Provider searches cost the agency money and quota: keep them modest.
        RateLimiter::for('flight-search', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('documents', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(300)->by('webhook:'.$request->ip()));
    }

    /**
     * Every queued job carries the agency it was dispatched for and runs inside
     * that agency's context, so background work stays tenant-scoped.
     */
    private function propagateTenantToQueuedJobs(): void
    {
        Queue::createPayloadUsing(fn () => ['agency_id' => app(TenantContext::class)->id()]);

        Event::listen(JobProcessing::class, function (JobProcessing $event) {
            $context = app(TenantContext::class);
            $context->clear();
            $agencyId = $event->job->payload()['agency_id'] ?? null;
            if ($agencyId && ($agency = Agency::query()->find($agencyId))) {
                $context->set($agency, 'queue');
            }
        });
        $clear = fn () => app(TenantContext::class)->clear();
        Event::listen(JobProcessed::class, $clear);
        Event::listen(JobFailed::class, $clear);
    }
}
