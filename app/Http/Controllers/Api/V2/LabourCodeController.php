<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\V2\LabourCodeResource;
use App\Models\AuditLog;
use App\Models\CustomLabourCode;
use App\Models\LabourCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LabourCodeController extends Controller
{
    /**
     * Search and list official + custom labour codes.
     *
     * Query params:
     *  - search:     string — code or description
     *  - chassis:    string — filter by vehicle chassis (first 6 chars used as prefix)
     *  - prefix:     string — filter by exact model prefix
     *  - group_code: array|int — filter by group codes (e.g. [26, 27])
     *  - per_page:   int — max 200, default 50
     */
    public function index(Request $request)
    {
        $official = DB::table('labour_codes')->select([
            'id',
            'model_prefix',
            'code',
            'labour_key',
            'description',
            'group_name',
            'time_hours',
            DB::raw('0 as is_custom'),
            DB::raw("'official' as source"),
            DB::raw('NULL as created_by_name'),
            DB::raw('NULL as odoo_job_card_ref'),
            'created_at',
            'updated_at',
        ]);

        $custom = DB::table('custom_labour_codes')
            ->whereNull('deleted_at')
            ->select([
                'id',
                'model_prefix',
                'code',
                'labour_key',
                'description',
                'group_name',
                'time_hours',
                DB::raw('1 as is_custom'),
                'source',
                'created_by_name',
                'odoo_job_card_ref',
                'created_at',
                'updated_at',
            ]);

        $applyFilters = function ($query) use ($request): void {
            if ($request->filled('group_code')) {
                $codes = is_array($request->group_code) ? $request->group_code : [$request->group_code];
                $query->where(function ($q) use ($codes) {
                    foreach ($codes as $code) {
                        $trimmed = trim((string) $code);
                        $q->orWhere('group_name', 'like', $trimmed.' - %')
                            ->orWhere('group_name', 'like', $trimmed.' %');
                    }
                });
            }

            if ($request->filled('chassis')) {
                $prefix = CustomLabourCode::extractPrefix((string) $request->chassis)
                    ?? substr(strtoupper((string) $request->chassis), 0, 6);
                $query->where('model_prefix', $prefix);
            }

            if ($request->filled('prefix')) {
                $query->where('model_prefix', strtoupper(trim((string) $request->prefix)));
            }

            if ($request->filled('search')) {
                $s = (string) $request->search;
                $query->where(fn ($q) => $q
                    ->where('code', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                );
            }
        };

        $applyFilters($official);
        $applyFilters($custom);

        $perPage = max(1, min((int) $request->get('per_page', 50), 200));

        $union = $official->unionAll($custom);
        $paginator = DB::query()
            ->fromSub($union, 'combined')
            ->orderBy('code')
            ->paginate($perPage);

        return LabourCodeResource::collection($paginator);
    }

    /**
     * Show a single official labour code.
     */
    public function show(int $id)
    {
        return new LabourCodeResource(LabourCode::findOrFail($id));
    }

    /**
     * Create a user-added custom labour code keyed by the exact 6-char chassis prefix.
     * Immediately available in search results.
     */
    public function storeCustom(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chassis' => 'required_without:model_prefix|nullable|string|min:6|max:50',
            'model_prefix' => 'required_without:chassis|nullable|string|min:6|max:10',
            'code' => 'required|string|max:100',
            'description' => 'required|string|max:1000',
            'time_hours' => 'required|numeric|min:0|max:999.99',
            'group_name' => 'nullable|string|max:255',
            'labour_key' => 'nullable|string|max:50',
            'created_by_name' => 'nullable|string|max:150',
            'odoo_job_card_ref' => 'nullable|string|max:100',
        ]);

        $rawPrefix = $validated['chassis'] ?? $validated['model_prefix'] ?? '';
        $prefix = CustomLabourCode::extractPrefix($rawPrefix);

        if ($prefix === null) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_prefix',
                'message' => 'A valid chassis or model prefix with at least 6 alphanumeric characters is required.',
            ], 422);
        }

        $code = strtoupper(trim($validated['code']));

        $existsOfficial = LabourCode::where('model_prefix', $prefix)
            ->where('code', $code)
            ->exists();
        $existsCustom = CustomLabourCode::where('model_prefix', $prefix)
            ->where('code', $code)
            ->exists();

        if ($existsOfficial || $existsCustom) {
            return response()->json([
                'success' => false,
                'error' => 'duplicate_code',
                'message' => "Labour code {$code} already exists for model prefix {$prefix}.",
            ], 422);
        }

        $record = CustomLabourCode::create([
            'model_prefix' => $prefix,
            'group_name' => ! empty($validated['group_name']) ? trim($validated['group_name']) : '99 - Custom',
            'labour_key' => ! empty($validated['labour_key']) ? strtoupper(trim($validated['labour_key'])) : $code,
            'code' => $code,
            'description' => trim($validated['description']),
            'time_hours' => (float) $validated['time_hours'],
            'created_by_user_id' => $request->user()?->id,
            'created_by_name' => ! empty($validated['created_by_name'])
                ? trim($validated['created_by_name'])
                : ($request->user()?->name ?: 'Odoo User'),
            'source' => 'odoo',
            'odoo_job_card_ref' => ! empty($validated['odoo_job_card_ref']) ? trim($validated['odoo_job_card_ref']) : null,
        ]);

        Cache::forget('health:archive_metadata');

        try {
            AuditLog::record(
                'created',
                $record,
                [],
                $record->only(['model_prefix', 'code', 'description', 'time_hours', 'source', 'odoo_job_card_ref']),
                "Custom labour code {$record->code} added for prefix {$record->model_prefix} via API"
            );
        } catch (\Throwable) {
        }

        $record->setAttribute('is_custom', true);

        return (new LabourCodeResource($record))
            ->additional(['success' => true])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Soft-delete a custom labour code.
     */
    public function destroyCustom(Request $request, int $id): JsonResponse
    {
        $record = CustomLabourCode::findOrFail($id);
        $snapshot = $record->only(['model_prefix', 'code', 'description', 'time_hours', 'source']);
        $record->delete();

        Cache::forget('health:archive_metadata');

        try {
            AuditLog::record(
                'deleted',
                $record,
                $snapshot,
                [],
                "Custom labour code {$record->code} ({$record->model_prefix}) soft-deleted via API"
            );
        } catch (\Throwable) {
        }

        return response()->json([
            'success' => true,
            'message' => "Custom labour code {$record->code} removed.",
        ]);
    }
}
