<?php

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Services\ErrorTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives errors that happened in a visitor's browser (JavaScript crashes,
 * failed page loads) so they are not invisible to the people running the site.
 * Public and rate limited; the report is scrubbed before it is logged.
 */
class ClientErrorController extends Controller
{
    public function __invoke(Request $request, ErrorTracker $tracker): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'kind' => ['required', 'string', 'in:error,unhandledrejection,render'],
            'url' => ['nullable', 'string', 'max:2000'],
            'stack' => ['nullable', 'string', 'max:8000'],
            'component_stack' => ['nullable', 'string', 'max:4000'],
            'release' => ['nullable', 'string', 'max:64'],
        ]);

        $tracker->browserError($data, $request->userAgent());

        return response()->json(['data' => ['received' => true]], 202);
    }
}
