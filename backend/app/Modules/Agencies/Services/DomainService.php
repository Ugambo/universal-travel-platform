<?php

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantResolver;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DomainService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantResolver $resolver,
        private readonly SubscriptionService $subscriptions,
        private readonly DnsTxtLookup $dns,
        private readonly AuditLogger $audit,
    ) {}

    public static function subdomainFor(string $slug): string
    {
        return $slug.'.'.TenantResolver::normalizeHost((string) config('tenancy.base_domain'));
    }

    /** Platform subdomains are verified by construction: the platform owns the base domain. */
    public function createPlatformSubdomain(Agency $agency): AgencyDomain
    {
        return $this->context->runAs($agency, function () use ($agency) {
            $domain = new AgencyDomain(['domain' => self::subdomainFor($agency->slug), 'type' => AgencyDomain::TYPE_SUBDOMAIN, 'is_primary' => ! AgencyDomain::query()->where('is_primary', true)->exists()]);
            $domain->verified_at = now();
            $domain->save();
            TenantResolver::forgetHost($domain->domain);

            return $domain;
        });
    }

    public function addCustomDomain(Agency $agency, string $host): AgencyDomain
    {
        $this->subscriptions->assertCustomDomainAllowed($agency);
        $host = TenantResolver::normalizeHost($host);
        $base = TenantResolver::normalizeHost((string) config('tenancy.base_domain'));

        if (! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            throw new ApiException('Enter a valid domain name, e.g. www.youragency.com.', 'invalid_domain');
        }
        if ($this->resolver->isCentralHost($host) || $host === $base || Str::endsWith($host, '.'.$base)) {
            throw new ApiException('This domain is reserved by the platform.', 'domain_reserved');
        }
        $exists = $this->context->withoutTenancy(fn () => AgencyDomain::query()->where('domain', $host)->exists());
        if ($exists) {
            throw ApiException::conflict('This domain is already registered.', 'domain_taken');
        }

        return $this->context->runAs($agency, function () use ($host) {
            $domain = new AgencyDomain(['domain' => $host, 'type' => AgencyDomain::TYPE_CUSTOM, 'is_primary' => false]);
            $domain->verification_token = Str::random(40);
            $domain->save();
            $this->audit->log('agency.domain.added', $domain, [], ['domain' => $host]);

            return $domain;
        });
    }

    public function verificationRecord(AgencyDomain $domain): array
    {
        return [
            'type' => 'TXT',
            'host' => config('tenancy.verification_record_prefix').'.'.$domain->domain,
            'value' => 'utp-verify='.$domain->verification_token,
        ];
    }

    /** Checks the DNS TXT record. Never marks a domain verified without the record being present. */
    public function verify(AgencyDomain $domain): AgencyDomain
    {
        if ($domain->isVerified()) {
            return $domain;
        }
        $record = $this->verificationRecord($domain);
        $found = in_array($record['value'], array_map('trim', $this->dns->txtRecords($record['host'])), true);

        $domain->last_checked_at = now();
        $domain->last_check_error = $found ? null : 'TXT record not found yet. DNS changes can take up to 48 hours.';
        if ($found) {
            $domain->verified_at = now();
        }
        $domain->save();

        if ($found) {
            TenantResolver::forgetHost($domain->domain);
            $this->audit->log('agency.domain.verified', $domain, [], ['domain' => $domain->domain]);
        }

        return $domain;
    }

    public function makePrimary(AgencyDomain $domain): AgencyDomain
    {
        if (! $domain->isVerified()) {
            throw new ApiException('Only verified domains can be primary.', 'domain_unverified');
        }
        DB::transaction(function () use ($domain) {
            AgencyDomain::query()->where('id', '!=', $domain->getKey())->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });
        $this->audit->log('agency.domain.primary', $domain, [], ['domain' => $domain->domain]);

        return $domain;
    }

    public function remove(AgencyDomain $domain): void
    {
        if ($domain->type === AgencyDomain::TYPE_SUBDOMAIN) {
            throw new ApiException('The platform subdomain cannot be removed.', 'domain_protected');
        }
        DB::transaction(function () use ($domain) {
            if ($domain->is_primary) {
                AgencyDomain::query()->where('type', AgencyDomain::TYPE_SUBDOMAIN)->update(['is_primary' => true]);
            }
            $domain->delete();
        });
        TenantResolver::forgetHost($domain->domain);
        $this->audit->log('agency.domain.removed', $domain, ['domain' => $domain->domain]);
    }
}
