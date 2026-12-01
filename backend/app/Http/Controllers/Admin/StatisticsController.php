<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StatisticsController extends Controller
{
    /**
     * Aggregated figures about members and loans for a fixed range.
     */
    public function index(Request $request, StatisticsService $statistics): JsonResponse
    {
        $validated = $request->validate([
            'range' => ['sometimes', 'string', Rule::in(array_keys(StatisticsService::RANGES))],
        ]);

        $range = $validated['range'] ?? StatisticsService::DEFAULT_RANGE;

        return response()->json($statistics->forRange(is_string($range) ? $range : StatisticsService::DEFAULT_RANGE));
    }
}
