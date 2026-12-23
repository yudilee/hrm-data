<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Services\SupersessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupersessionController extends Controller
{
    public function __construct(protected SupersessionService $service) {}

    /**
     * Single part number supersession lookup with full family & interchangeability metadata.
     */
    public function show(string $part): JsonResponse
    {
        $result = $this->service->lookup($part);

        return response()->json([
            'success' => true,
            'data' => $result,
        ])->header('Cache-Control', 'private, max-age=3600');
    }

    /**
     * Batch supersession lookup (max 100 part numbers).
     */
    public function batch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'part_numbers' => 'required|array|min:1|max:100',
            'part_numbers.*' => 'required|string|max:100',
        ]);

        $results = $this->service->batchLookup($validated['part_numbers']);

        return response()->json([
            'success' => true,
            'count' => count($results),
            'data' => $results,
        ]);
    }

    /**
     * Autocomplete part numbers matching the prefix.
     */
    public function autocomplete(Request $request): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $limit = max(1, min((int) $request->query('limit', 10), 25));

        return response()->json([
            'success' => true,
            'data' => $this->service->autocomplete($query, $limit),
        ]);
    }
}
