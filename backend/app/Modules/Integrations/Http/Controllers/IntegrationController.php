<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\IntegrationRegistry;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Services\IntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    public function __construct(private readonly IntegrationService $integrations, private readonly IntegrationRegistry $registry) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->integrations->list()]);
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        $this->registry->get($provider);
        $data = $request->validate([
            'mode' => ['sometimes', Rule::in([IntegrationConnection::SANDBOX, IntegrationConnection::PRODUCTION])],
            'is_enabled' => ['sometimes', 'boolean'],
            'credentials' => ['sometimes', 'array', 'max:10'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $this->integrations->update($provider, $data, $request->user())]);
    }

    public function check(string $provider): JsonResponse
    {
        return response()->json(['data' => $this->integrations->check($provider)]);
    }

    public function destroy(string $provider): JsonResponse
    {
        $this->integrations->remove($provider);

        return response()->json(null, 204);
    }
}
