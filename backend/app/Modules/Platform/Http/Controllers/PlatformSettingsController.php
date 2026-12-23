<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\DomainService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Media\Services\MediaService;
use App\Modules\Payments\Gateways\GatewayAdapter;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Platform\Notifications\PlatformMessage;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Platform-wide settings and branding, payment gateways offered to agencies, and agency domains. */
class PlatformSettingsController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly GatewayRegistry $gateways,
        private readonly AuditLogger $audit,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->state()]);
    }

    public function update(Request $request): JsonResponse
    {
        $keys = $this->gatewayKeys();
        $color = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $image = ['nullable', 'string', 'max:500', 'regex:#^(https://|/storage/)#'];
        $data = $request->validate([
            'general' => ['sometimes', 'array'],
            'general.name' => ['sometimes', 'required', 'string', 'max:120'],
            'general.support_email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'general.support_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'general.default_timezone' => ['sometimes', 'required', 'timezone:all'],
            'general.default_currency' => ['sometimes', 'required', Rule::in(PlatformSettings::CURRENCIES)],
            'general.allow_agency_self_registration' => ['sometimes', 'boolean'],
            'general.require_admin_two_factor' => ['sometimes', 'boolean'],
            'branding' => ['sometimes', 'array'],
            'branding.logo_url' => $image,
            'branding.favicon_url' => $image,
            'branding.primary_color' => $color,
            'branding.accent_color' => $color,
            'payment_gateways' => ['sometimes', 'array:'.implode(',', $keys)],
            'payment_gateways.*' => ['boolean'],
        ], ['branding.*_url.regex' => 'Use an https:// link or upload an image.']);

        if (($data['general']['require_admin_two_factor'] ?? false) && ! $request->user()->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['general.require_admin_two_factor' => 'Turn on two-step sign-in for your own account first (My account).']);
        }

        $before = PlatformSettings::all($keys);
        PlatformSettings::update($data);
        $after = PlatformSettings::all($keys);
        $changed = [];
        foreach ($after as $group => $values) {
            foreach ($values as $k => $v) {
                if (($before[$group][$k] ?? null) !== $v) {
                    $changed[$group][$k] = ['from' => $before[$group][$k] ?? null, 'to' => $v];
                }
            }
        }
        if ($changed !== []) {
            $this->audit->log('platform.settings.updated', null, array_map(fn ($g) => array_map(fn ($c) => $c['from'], $g), $changed),
                array_map(fn ($g) => array_map(fn ($c) => $c['to'], $g), $changed), userId: $request->user()->getKey());
        }

        return response()->json(['message' => 'Settings saved.', 'data' => $this->state()]);
    }

    public function uploadBranding(Request $request, MediaService $media): JsonResponse
    {
        $data = $request->validate([
            'slot' => ['required', 'in:logo,favicon'],
            'file' => ['required', 'file', 'max:'.config('platform.uploads.image_max_kb'), 'mimes:'.implode(',', config('platform.uploads.image_mimes'))],
        ]);
        $item = $media->store($data['file'], null, 'platform-branding', $request->user());
        $key = $data['slot'].'_url';
        $old = PlatformSettings::branding()[$key];
        PlatformSettings::update(['branding' => [$key => $item->url]]);
        $this->audit->log('platform.settings.updated', null, ['branding' => [$key => $old]], ['branding' => [$key => $item->url]], userId: $request->user()->getKey());

        return response()->json(['data' => ['url' => $item->url, 'settings' => $this->state()]], 201);
    }

    /** Per gateway: whether agencies may use it, and how many agencies have it set up. No credentials. */
    public function gateways(): JsonResponse
    {
        $data = $this->context->withoutTenancy(function () {
            $offered = PlatformSettings::gateways($this->gatewayKeys());
            $configs = PaymentGateway::query()->selectRaw('gateway, mode, is_enabled, count(*) as n')->whereNotNull('secret_key')->groupBy('gateway', 'mode', 'is_enabled')->get();
            $since = now()->subDays(30);
            $payments = Payment::query()->selectRaw('gateway, status, count(*) as n')->where('created_at', '>=', $since)->whereNotNull('gateway')->groupBy('gateway', 'status')->get();

            return array_map(function (GatewayAdapter $a) use ($offered, $configs, $payments) {
                $rows = $configs->where('gateway', $a->key());
                $pays = $payments->where('gateway', $a->key());

                return [
                    'gateway' => $a->key(),
                    'label' => $a->label(),
                    'offered' => $offered[$a->key()] ?? true,
                    'agencies_configured' => (int) $rows->sum('n'),
                    'agencies_enabled_test' => (int) $rows->where('is_enabled', true)->where('mode', 'test')->sum('n'),
                    'agencies_enabled_live' => (int) $rows->where('is_enabled', true)->where('mode', 'live')->sum('n'),
                    'payments_30d' => ['succeeded' => (int) $pays->where('status', Payment::SUCCEEDED)->sum('n'), 'total' => (int) $pays->sum('n')],
                    'supported_currencies' => $a->currencies(),
                ];
            }, $this->gateways->all());
        });

        return response()->json(['data' => $data]);
    }

    public function domains(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:subdomain,custom'],
            'status' => ['nullable', 'in:verified,unverified'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->context->withoutTenancy(function () use ($data) {
            $q = AgencyDomain::query()->with('agency:id,uuid,name,slug,status')->orderByRaw('verified_at is not null')->orderByDesc('created_at');
            if (! empty($data['search'])) {
                $term = '%'.addcslashes($data['search'], '%_\\').'%';
                $q->where(fn ($w) => $w->where('domain', 'like', $term)->orWhereHas('agency', fn ($a) => $a->where('name', 'like', $term)));
            }
            if (! empty($data['type'])) {
                $q->where('type', $data['type']);
            }
            if (($data['status'] ?? null) === 'verified') {
                $q->whereNotNull('verified_at');
            } elseif (($data['status'] ?? null) === 'unverified') {
                $q->whereNull('verified_at');
            }

            return $q->paginate($data['per_page'] ?? 25);
        });

        return response()->json([
            'data' => collect($page->items())->map(fn (AgencyDomain $d) => $this->presentDomain($d))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'base_domain' => config('tenancy.base_domain')],
        ]);
    }

    public function checkDomain(Request $request, DomainService $domains, int $domain): JsonResponse
    {
        [$record, $agency] = $this->findDomain($domain);
        $record = $this->context->runAs($agency, fn () => $domains->verify($record));

        return response()->json(['message' => $record->isVerified() ? 'Domain verified.' : 'The TXT record was not found yet.', 'data' => $this->presentDomain($record->setRelation('agency', $agency))]);
    }

    public function removeDomain(Request $request, DomainService $domains, int $domain): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        [$record, $agency] = $this->findDomain($domain);
        $this->context->runAs($agency, fn () => $domains->remove($record));
        $this->audit->log('platform.domain.removed', $record, ['domain' => $record->domain], ['reason' => $data['reason']], agencyId: $agency->getKey(), userId: $request->user()->getKey());
        if ($agency->email) {
            Notification::route('mail', $agency->email)->notify(new PlatformMessage('domain.removed', "Domain {$record->domain} removed",
                ["The platform operator removed the custom domain {$record->domain} from {$agency->name}. Your website stays available at your platform address.", "Reason: {$data['reason']}"]));
        }

        return response()->json(['message' => 'Domain removed.']);
    }

    /** @return array{0: AgencyDomain, 1: Agency} */
    private function findDomain(int $id): array
    {
        $record = $this->context->withoutTenancy(fn () => AgencyDomain::query()->with('agency')->find($id)) ?? throw ApiException::notFound('Domain not found.');

        return [$record, $record->agency];
    }

    private function presentDomain(AgencyDomain $d): array
    {
        return [
            'id' => $d->id,
            'domain' => $d->domain,
            'type' => $d->type,
            'is_primary' => $d->is_primary,
            'verified_at' => $d->verified_at?->toIso8601String(),
            'last_checked_at' => $d->last_checked_at?->toIso8601String(),
            'last_check_error' => $d->last_check_error,
            'created_at' => $d->created_at?->toIso8601String(),
            'agency' => $d->agency ? $d->agency->only(['uuid', 'name', 'slug', 'status']) : null,
        ];
    }

    /** @return list<string> */
    private function gatewayKeys(): array
    {
        return array_map(fn (GatewayAdapter $a) => $a->key(), $this->gateways->all());
    }

    private function state(): array
    {
        return PlatformSettings::all($this->gatewayKeys()) + ['meta' => [
            'currencies' => PlatformSettings::CURRENCIES,
            'gateways' => array_map(fn (GatewayAdapter $a) => ['key' => $a->key(), 'label' => $a->label()], $this->gateways->all()),
            'base_domain' => config('tenancy.base_domain'),
            'central_domains' => array_values(config('tenancy.central_domains')),
        ]];
    }
}
