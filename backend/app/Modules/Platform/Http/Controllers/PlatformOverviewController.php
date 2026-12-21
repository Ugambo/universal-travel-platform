<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\PlatformAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Platform-wide statistics computed from live records (explicit cross-tenant read). */
class PlatformOverviewController extends Controller
{
    public function __invoke(Request $request, PlatformAnalytics $analytics): JsonResponse
    {
        $data = $request->validate(['range' => ['nullable', Rule::in(PlatformAnalytics::RANGES)]]);

        return response()->json(['data' => $analytics->overview($data['range'] ?? '30d')]);
    }
}
