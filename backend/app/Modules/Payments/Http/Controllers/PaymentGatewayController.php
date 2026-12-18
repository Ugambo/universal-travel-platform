<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Services\GatewaySettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The agency's own gateway credentials (payment_gateways.manage). */
class PaymentGatewayController extends Controller
{
    public function __construct(private readonly GatewaySettingsService $settings) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->settings->list()]);
    }

    public function update(Request $request, string $gateway): JsonResponse
    {
        $this->assertKnown($gateway);
        $data = $request->validate([
            'mode' => ['sometimes', Rule::in(['test', 'live'])],
            'is_enabled' => ['sometimes', 'boolean'],
            'public_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'secret_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'webhook_secret' => ['sometimes', 'nullable', 'string', 'max:255'],
            'currencies' => ['sometimes', 'array', 'max:20'],
            'currencies.*' => ['string', 'size:3', 'alpha'],
        ]);

        return response()->json(['data' => $this->settings->update($gateway, $data, $request->user())]);
    }

    public function check(string $gateway): JsonResponse
    {
        $this->assertKnown($gateway);

        return response()->json(['data' => $this->settings->check($gateway)]);
    }

    public function destroy(string $gateway): JsonResponse
    {
        $this->assertKnown($gateway);
        $this->settings->remove($gateway);

        return response()->json(['message' => 'Credentials removed.']);
    }

    private function assertKnown(string $gateway): void
    {
        abort_unless(in_array($gateway, GatewayRegistry::keys(), true), 404);
    }
}
