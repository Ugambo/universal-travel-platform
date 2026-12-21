<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Services\SystemStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemStatusController extends Controller
{
    public function __construct(private readonly SystemStatus $status) {}

    /** Platform console: GET /api/v1/admin/system-status (platform.system.view). */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->status->report()]);
    }

    /**
     * External monitoring: GET /api/v1/health/details with
     * "Authorization: Bearer <MONITORING_TOKEN>". 200 unless a check is
     * critical (then 503), so an uptime monitor alerts on the status code.
     * Returns 404 while no token (of at least 32 characters) is configured.
     */
    public function monitor(Request $request): JsonResponse
    {
        $token = (string) config('platform.monitoring.token');
        if (strlen($token) < 32) {
            abort(404);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Invalid monitoring token.', 'code' => 'unauthenticated'], 401);
        }

        $report = $this->status->report();

        return response()->json($report, $report['status'] === SystemStatus::CRITICAL ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
