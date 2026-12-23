<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\V2\ServiceHistoryResource;
use App\Http\Resources\V2\VehicleResource;
use App\Models\MasterVehicle;
use App\Models\ServiceHistory;
use Illuminate\Http\Request;

class VehicleController extends Controller
{
    /**
     * List vehicles (paginated, filterable).
     *
     * Query params:
     *  - search:        string  — registration_no, chassis_no, engine_no
     *  - franchise:     string  — filter by true_franchise
     *  - branch:        string  — filter by branch in branches_visited JSON
     *  - multi_branch:  bool    — "true" = vehicles that visited more than 1 branch
     *  - updated_after: ISO date
     *  - sort:          string  — field to sort by (default: last_service_date)
     *  - direction:     asc|desc
     *  - per_page:      int     — max 200, default 50
     */
    public function index(Request $request)
    {
        $query = MasterVehicle::with('customer');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q
                ->where('registration_no', 'like', "%$s%")
                ->orWhere('chassis_no', 'like', "%$s%")
                ->orWhere('engine_no', 'like', "%$s%")
                ->orWhere('description', 'like', "%$s%")
            );
        }

        if ($request->filled('franchise')) {
            $query->where('true_franchise', $request->franchise);
        }

        if ($request->filled('branch')) {
            $query->whereJsonContains('branches_visited', $request->branch);
        }

        if ($request->boolean('multi_branch')) {
            $query->whereRaw('JSON_LENGTH(branches_visited) > 1');
        }

        if ($request->filled('updated_after')) {
            $query->where('updated_at', '>=', $request->updated_after);
        }

        $allowed = ['registration_no', 'chassis_no', 'description', 'last_service_date', 'true_franchise'];
        $sort = in_array($request->sort, $allowed) ? $request->sort : 'last_service_date';
        $direction = $request->direction === 'asc' ? 'asc' : 'desc';
        $perPage = min((int) $request->get('per_page', 50), 200);

        $query->orderBy($sort, $direction);

        return VehicleResource::collection($query->paginate($perPage));
    }

    /**
     * Show a single vehicle with its customer details.
     */
    public function show(string $id)
    {
        // Support lookup by ID or registration_no
        $vehicle = MasterVehicle::with('customer')
            ->where('id', $id)
            ->orWhere('registration_no', $id)
            ->orWhere('chassis_no', $id)
            ->firstOrFail();

        return new VehicleResource($vehicle);
    }

    /**
     * Outbound pre-Odoo archive history for one chassis (hrm-data → Odoo).
     *
     * Read-only lookup by chassis number. Returns DMS FoxPro visits with
     * labours and parts, archive cutover metadata, and pagination meta.
     * Odoo matches by chassis/default_code on its side; no Odoo sync here.
     */
    public function preOdooHistory(Request $request, string $chassis)
    {
        $normalized = strtoupper(trim($chassis));

        $vehicle = MasterVehicle::with('customer')
            ->where('chassis_no', $normalized)
            ->first();

        $query = ServiceHistory::query()
            ->with(['labours', 'parts'])
            ->where('CHASN', $normalized);

        if ($request->filled('date_from')) {
            $query->where('DINVN', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('DINVN', '<=', $request->date_to);
        }

        if (! $vehicle && ! (clone $query)->exists()) {
            return response()->json([
                'success' => false,
                'error' => 'not_found',
                'message' => "No pre-Odoo vehicle or history found for chassis {$normalized}.",
            ], 404);
        }

        $perPage = min(max((int) $request->get('per_page', 50), 1), 200);

        $paginator = $query
            ->orderByDesc('DINVN')
            ->orderByDesc('id')
            ->paginate($perPage);

        $visits = collect($paginator->items())->map(function (ServiceHistory $history) {
            $effectiveDate = $history->DRECV ?? $history->DINVN;

            return [
                'id' => $history->id,
                'wip_no' => $history->CJOBN,
                'invoice_no' => $history->CINVN,
                'branch' => $history->source,
                'plate_no' => $history->CNPOL,
                'chassis_no' => $history->CHASN,
                'date_received' => $history->DRECV?->toDateString(),
                'date_invoiced' => $history->DINVN?->toDateString(),
                'effective_date' => $effectiveDate?->toDateString(),
                'km_pos' => $history->EKMPOS,
                'customer_code' => $history->CCUST,
                'customer_name' => $history->ENAME,
                'labour_total' => (float) $history->ALBRS,
                'part_total' => (float) $history->ASPTS,
                'sublet_total' => (float) $history->ASSPS,
                'amount' => (float) $history->AMTRS,
                'origin' => $history->origin,
                'is_pre_odoo' => (bool) $history->is_pre_odoo,
                'labours' => $history->labours->map(fn ($labour) => [
                    'code' => $labour->CDJOB,
                    'description' => $labour->EMJOB,
                    'allowed_hours' => (float) $labour->QHOUR,
                    'taken' => (float) $labour->TAKEN,
                    'net' => (float) $labour->NET,
                ])->values(),
                'parts' => $history->parts->map(fn ($part) => [
                    'part_no' => $part->CPART,
                    'description' => $part->EDESC,
                    'quantity' => (float) $part->QRECV,
                    'unit_price' => (float) $part->ASPPRC,
                    'fifo_price' => (float) $part->AFIFO,
                    'discount' => (float) $part->ADISCG,
                ])->values(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'vehicle' => $vehicle ? [
                    'id' => $vehicle->id,
                    'chassis_no' => $vehicle->chassis_no,
                    'registration_no' => $vehicle->registration_no,
                    'engine_no' => $vehicle->engine_no,
                    'model' => $vehicle->model,
                    'variant' => $vehicle->variant,
                    'description' => $vehicle->description,
                    'last_service_date' => $vehicle->last_service_date?->toDateString(),
                ] : null,
                'archive' => [
                    'origin' => 'dms_foxpro',
                    'is_pre_odoo' => true,
                    'data_as_of' => config('archive.archive_end_date'),
                    'cutover_date' => config('archive.cutover_date'),
                ],
                'visits' => $visits,
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * Get service history records for a vehicle.
     *
     * Query params:
     *  - per_page: int — max 200, default 50
     *  - updated_after: ISO date
     */
    public function serviceHistory(Request $request, int $id)
    {
        $vehicle = MasterVehicle::findOrFail($id);

        $query = $vehicle->serviceHistories()->with(['labours', 'parts']);

        if ($request->filled('updated_after')) {
            $query->where('updated_at', '>=', $request->updated_after);
        }

        $perPage = min((int) $request->get('per_page', 50), 200);

        return ServiceHistoryResource::collection(
            $query->orderByDesc('DINVN')->paginate($perPage)
        );
    }
}
