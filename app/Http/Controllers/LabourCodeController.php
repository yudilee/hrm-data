<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomLabourCode;
use App\Models\LabourCode;
use App\Models\MasterVehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LabourCodeController extends Controller
{
    public function searchPage()
    {
        return view('labour-search');
    }

    /**
     * Search official + custom labour codes based on the provided chassis number.
     * Extracts the exact first 6 alphanumeric characters to find the model prefix.
     */
    public function search(Request $request): JsonResponse
    {
        $chassis = (string) $request->input('chassis_number', '');
        $prefix = CustomLabourCode::extractPrefix($chassis);

        if ($prefix === null) {
            return response()->json([
                'error' => 'Please provide a valid chassis number (at least 6 alphanumeric characters).',
            ], 400);
        }

        $official = LabourCode::ofPrefix($prefix)
            ->orderBy('group_name')
            ->orderBy('code')
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'model_prefix' => $item->model_prefix,
                'group_name' => $item->group_name,
                'labour_key' => $item->labour_key,
                'code' => $item->code,
                'description' => $item->description,
                'time_hours' => (float) $item->time_hours,
                'is_custom' => false,
                'source' => 'official',
                'created_by_name' => null,
                'odoo_job_card_ref' => null,
            ]);

        $custom = CustomLabourCode::ofPrefix($prefix)
            ->orderBy('group_name')
            ->orderBy('code')
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'model_prefix' => $item->model_prefix,
                'group_name' => $item->group_name,
                'labour_key' => $item->labour_key,
                'code' => $item->code,
                'description' => $item->description,
                'time_hours' => (float) $item->time_hours,
                'is_custom' => true,
                'source' => $item->source,
                'created_by_name' => $item->created_by_name,
                'odoo_job_card_ref' => $item->odoo_job_card_ref,
            ]);

        $codes = $official->concat($custom)
            ->sortBy([
                ['group_name', 'asc'],
                ['code', 'asc'],
            ])
            ->values();

        $vehicle_id = null;
        if (strlen($chassis) >= 17) {
            $vehicle = MasterVehicle::where('chassis_no', strtoupper(trim($chassis)))->first();
            if ($vehicle) {
                $vehicle_id = $vehicle->id;
            }
        }

        return response()->json([
            'model_prefix' => $prefix,
            'total_results' => $codes->count(),
            'custom_count' => $custom->count(),
            'vehicle_id' => $vehicle_id,
            'data' => $codes,
        ]);
    }

    /**
     * Create a custom labour code directly from the Labour Search web UI.
     */
    public function storeCustom(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chassis' => 'required|string|min:6|max:50',
            'code' => 'required|string|max:100',
            'description' => 'required|string|max:1000',
            'time_hours' => 'required|numeric|min:0|max:999.99',
            'group_name' => 'nullable|string|max:255',
            'odoo_job_card_ref' => 'nullable|string|max:100',
        ]);

        $prefix = CustomLabourCode::extractPrefix($validated['chassis']);
        if ($prefix === null) {
            return response()->json([
                'error' => 'Please enter a valid chassis number with at least 6 alphanumeric characters.',
            ], 422);
        }

        $code = strtoupper(trim($validated['code']));

        $existsOfficial = LabourCode::where('model_prefix', $prefix)->where('code', $code)->exists();
        $existsCustom = CustomLabourCode::where('model_prefix', $prefix)->where('code', $code)->exists();

        if ($existsOfficial || $existsCustom) {
            return response()->json([
                'error' => "Labour code {$code} already exists for prefix {$prefix}.",
            ], 422);
        }

        $record = CustomLabourCode::create([
            'model_prefix' => $prefix,
            'group_name' => ! empty($validated['group_name']) ? trim($validated['group_name']) : '99 - Custom',
            'labour_key' => $code,
            'code' => $code,
            'description' => trim($validated['description']),
            'time_hours' => (float) $validated['time_hours'],
            'created_by_user_id' => $request->user()?->id,
            'created_by_name' => $request->user()?->name ?: 'HRM User',
            'source' => 'hrm',
            'odoo_job_card_ref' => ! empty($validated['odoo_job_card_ref']) ? trim($validated['odoo_job_card_ref']) : null,
        ]);

        Cache::forget('health:archive_metadata');

        try {
            AuditLog::record(
                'created',
                $record,
                [],
                $record->only(['model_prefix', 'code', 'description', 'time_hours', 'source']),
                "Custom labour code {$record->code} added for prefix {$record->model_prefix} via Web UI"
            );
        } catch (\Throwable) {
        }

        return response()->json([
            'success' => true,
            'message' => "Custom labour code {$record->code} saved for prefix {$record->model_prefix}.",
            'data' => $record,
        ], 201);
    }

    /**
     * Soft-delete a custom labour code (admin only).
     */
    public function destroyCustom(int $id): JsonResponse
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
                "Custom labour code {$record->code} ({$record->model_prefix}) removed via Web UI"
            );
        } catch (\Throwable) {
        }

        return response()->json([
            'success' => true,
            'message' => "Custom labour code {$record->code} removed.",
        ]);
    }
}
