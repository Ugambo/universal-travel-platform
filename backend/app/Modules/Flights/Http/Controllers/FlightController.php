<?php

namespace App\Modules\Flights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Flights\Models\Airport;
use App\Modules\Flights\Services\FlightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FlightController extends Controller
{
    public function __construct(private readonly FlightService $flights) {}

    /** Airport look-up for search forms (reference data, no tenant data). */
    public function airports(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);

        return response()->json(['data' => Airport::query()->matching($data['q'])->limit(10)->get()->map->toSummary()]);
    }

    public function availability(): JsonResponse
    {
        return response()->json(['data' => $this->flights->availability(public: true)]);
    }

    public function search(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->flights->search($request->all(), public: true)]);
    }

    public function staffAvailability(): JsonResponse
    {
        return response()->json(['data' => $this->flights->availability(public: false)]);
    }

    /** Staff fare look-up while quoting; sandbox connections are allowed here and labelled. */
    public function staffSearch(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->flights->search($request->all(), public: false)]);
    }
}
