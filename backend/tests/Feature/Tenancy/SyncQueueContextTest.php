<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Tests\TestCase;

class SyncQueueContextTest extends TestCase
{
    public function test_a_job_run_in_process_hands_the_callers_agency_context_back(): void
    {
        $alpha = $this->createAgency('alpha-tours');
        $beta = $this->createAgency('beta-tours');
        $context = $this->tenant();

        $seen = $context->runAs($beta, function () use ($alpha, $context) {
            $inner = $context->runAs($alpha, function () use ($context) {
                ProbeJob::dispatch(); // sync queue in tests: runs here, as the dispatching agency

                return [ProbeJob::$seen, $context->id()];
            });

            return [...$inner, $context->id()];
        });

        $this->assertSame([$alpha->id, $alpha->id, $beta->id], $seen, 'the job ran as alpha, and both callers kept their agency afterwards');
        $this->assertFalse($context->has());
    }
}

class ProbeJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public static ?int $seen = null;

    public function handle(TenantContext $context): void
    {
        self::$seen = $context->id();
    }
}
