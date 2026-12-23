<?php

namespace App\Modules\Tenancy;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use Closure;

/**
 * Holds the agency (tenant) the current request / job / command is acting for.
 *
 * Tenant-owned models are filtered by this context and FAIL CLOSED: when no
 * tenant is set, tenant-owned queries return nothing and writes throw, unless
 * code has explicitly opted into a cross-tenant operation with withoutTenancy().
 */
class TenantContext
{
    private ?Agency $agency = null;

    /** How the tenant was resolved: domain | header | standalone | manual */
    private ?string $source = null;

    private int $bypassDepth = 0;

    public function set(Agency $agency, string $source = 'manual'): void
    {
        $this->agency = $agency;
        $this->source = $source;
    }

    public function clear(): void
    {
        $this->agency = null;
        $this->source = null;
    }

    public function agency(): ?Agency
    {
        return $this->agency;
    }

    public function id(): ?int
    {
        return $this->agency?->getKey();
    }

    public function source(): ?string
    {
        return $this->source;
    }

    public function has(): bool
    {
        return $this->agency !== null;
    }

    public function require(): Agency
    {
        return $this->agency ?? throw new TenantContextMissing;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /** @return array{0: ?Agency, 1: ?string, 2: int} */
    public function snapshot(): array
    {
        return [$this->agency, $this->source, $this->bypassDepth];
    }

    /** @param array{0: ?Agency, 1: ?string, 2: int} $snapshot */
    public function restore(array $snapshot): void
    {
        [$this->agency, $this->source, $this->bypassDepth] = $snapshot;
    }

    /**
     * Run a callback as a specific agency, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Agency $agency, Closure $callback): mixed
    {
        [$prevAgency, $prevSource, $prevBypass] = [$this->agency, $this->source, $this->bypassDepth];
        $this->set($agency, 'manual');
        $this->bypassDepth = 0;

        try {
            return $callback();
        } finally {
            [$this->agency, $this->source, $this->bypassDepth] = [$prevAgency, $prevSource, $prevBypass];
        }
    }

    /**
     * Explicitly opt into a cross-tenant operation (platform administration,
     * reporting, maintenance commands). Use sparingly and only behind platform
     * authorization.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
