<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Services\WebhookService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/payments/{gateway}/{agency-uuid}. Authenticated by the gateway's signature only. */
class WebhookController extends Controller
{
    public function __construct(private readonly WebhookService $webhooks, private readonly TenantContext $context) {}

    public function __invoke(Request $request, string $gateway, string $agency): JsonResponse
    {
        abort_unless(in_array($gateway, GatewayRegistry::keys(), true) && preg_match('/^[0-9a-f-]{36}$/i', $agency), 404);
        // On an agency's own domain, the URL must name that same agency.
        if ($this->context->has() && $this->context->agency()?->uuid !== $agency) {
            abort(404);
        }
        $model = $this->context->withoutTenancy(fn () => Agency::query()->where('uuid', $agency)->first());
        abort_unless($model !== null, 404);

        return response()->json($this->webhooks->handle($gateway, $model, $request));
    }
}
