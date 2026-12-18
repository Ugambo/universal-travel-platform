<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (Throwable) {
            $db = 'unavailable';
        }

        return response()->json(['status' => $db === 'ok' ? 'ok' : 'degraded', 'database' => $db, 'time' => now()->toIso8601String()], $db === 'ok' ? 200 : 503);
    }
}
