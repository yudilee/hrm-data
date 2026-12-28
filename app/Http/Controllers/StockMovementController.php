<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockMovementController extends Controller
{
    public function index(Request $request)
    {
        $sources = DB::table('stock_monthly_balances')
            ->select('source')->distinct()->orderBy('source')->pluck('source');

        if ($sources->isEmpty()) {
            return view('stock-movement.index', [
                'sources' => $sources,
                'periods' => collect(),
                'warehouses' => collect(),
                'balances' => null,
                'source' => null,
                'period' => null,
                'warehouse' => null,
                'search' => '',
                'summary' => [
                    'parts' => 0, 'opening_qty' => 0.0, 'movement_qty' => 0.0,
                    'closing_qty' => 0.0, 'closing_value' => 0.0,
                ],
                'periodLabel' => null,
                'previousPeriod' => null,
                'importedMonths' => 0,
            ]);
        }

        $source = (string) $request->query('source', $sources->first());
        if (! $sources->contains($source)) {
            $source = (string) $sources->first();
        }

        $periods = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->select('period')->distinct()->orderByDesc('period')->pluck('period');

        $period = (string) $request->query('period', $periods->first());
        if (! $periods->contains($period)) {
            $period = (string) $periods->first();
        }

        $importedMonths = DB::table('stock_monthly_balances')
            ->where('source', $source)->distinct()->count('period');

        $warehouses = DB::table('stock_monthly_balances')
            ->where('source', $source)->where('period', $period)
            ->select('warehouse')->distinct()->orderBy('warehouse')->pluck('warehouse');

        $warehouse = (string) $request->query('warehouse', '');
        if ($warehouse === '' || ! $warehouses->contains($warehouse)) {
            $warehouse = '';
        }

        $search = trim((string) $request->query('search', ''));
        $previousPeriod = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->where('period', '<', $period)
            ->max('period') ?: null;

        $applyFilters = function ($query) use ($source, $period, $warehouse, $search) {
            $query->where('source', $source)->where('period', $period);
            if ($warehouse !== '') {
                $query->where('warehouse', $warehouse);
            }
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('part_code', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            }

            return $query;
        };

        $base = $applyFilters(DB::table('stock_monthly_balances'));
        $summaryRow = (clone $base)
            ->selectRaw('COUNT(*) as parts_count, COALESCE(SUM(qty), 0) as qty_sum, COALESCE(SUM(qty * cost_price), 0) as value_sum')
            ->first();

        $openingSum = 0.0;
        if ($previousPeriod !== null) {
            $prevQuery = DB::table('stock_monthly_balances')
                ->where('source', $source)->where('period', $previousPeriod);
            if ($warehouse !== '') {
                $prevQuery->where('warehouse', $warehouse);
            }
            if ($search !== '') {
                $prevQuery->where(function ($q) use ($search) {
                    $q->where('part_code', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            }
            $openingSum = (float) $prevQuery->sum('qty');
        }

        $balances = $applyFilters(DB::table('stock_monthly_balances'))
            ->orderBy('description')
            ->orderBy('part_code')
            ->orderBy('warehouse')
            ->paginate(50)
            ->withQueryString();

        $pageRows = $balances->getCollection();
        $previousMap = collect();
        if ($previousPeriod !== null && $pageRows->isNotEmpty()) {
            $partCodes = $pageRows->pluck('part_code')->unique()->values()->all();
            $warehouseCodes = $pageRows->pluck('warehouse')->unique()->values()->all();
            $previousMap = DB::table('stock_monthly_balances')
                ->where('source', $source)->where('period', $previousPeriod)
                ->whereIn('part_code', $partCodes)->whereIn('warehouse', $warehouseCodes)
                ->get(['warehouse', 'part_code', 'qty'])
                ->keyBy(fn ($r) => $r->warehouse.'|'.$r->part_code)
                ->map(fn ($r) => (float) $r->qty);
        }

        $balances->setCollection($pageRows->map(function ($row) use ($previousMap) {
            $row->opening_qty = (float) ($previousMap[$row->warehouse.'|'.$row->part_code] ?? 0.0);
            $row->movement_qty = (float) $row->qty - $row->opening_qty;
            $row->stock_value = (float) $row->qty * (float) $row->cost_price;

            return $row;
        }));

        $closingQty = (float) ($summaryRow->qty_sum ?? 0);
        $summary = [
            'parts' => (int) ($summaryRow->parts_count ?? 0),
            'opening_qty' => $openingSum,
            'movement_qty' => $closingQty - $openingSum,
            'closing_qty' => $closingQty,
            'closing_value' => (float) ($summaryRow->value_sum ?? 0),
        ];

        return view('stock-movement.index', [
            'sources' => $sources,
            'periods' => $periods,
            'warehouses' => $warehouses,
            'balances' => $balances,
            'source' => $source,
            'period' => $period,
            'warehouse' => $warehouse,
            'search' => $search,
            'summary' => $summary,
            'periodLabel' => Carbon::createFromFormat('Y-m-d', $period.'-01')->format('M Y'),
            'previousPeriod' => $previousPeriod,
            'importedMonths' => $importedMonths,
        ]);
    }

    public function part(Request $request)
    {
        $source = (string) $request->query('source', '');
        $period = (string) $request->query('period', '');
        $warehouse = (string) $request->query('warehouse', '');
        $partCode = (string) $request->query('part_code', '');

        if ($source === '' || $period === '' || $partCode === '') {
            abort(404);
        }

        $historyQuery = DB::table('stock_monthly_balances')
            ->where('source', $source)->where('warehouse', $warehouse)->where('part_code', $partCode);
        $historyRaw = (clone $historyQuery)->orderBy('period')->get();

        if ($historyRaw->isEmpty()) {
            abort(404);
        }

        $historyRows = [];
        $previousQty = 0.0;
        $selected = null;
        foreach ($historyRaw as $row) {
            $opening = $previousQty;
            $closing = (float) $row->qty;
            $item = [
                'period' => $row->period,
                'period_label' => Carbon::createFromFormat('Y-m-d', $row->period.'-01')->format('M Y'),
                'opening_qty' => $opening,
                'movement_qty' => $closing - $opening,
                'closing_qty' => $closing,
                'cost_price' => (float) $row->cost_price,
                'sale_price' => (float) $row->sale_price,
                'stock_value' => $closing * (float) $row->cost_price,
                'description' => $row->description,
            ];
            if ($row->period === $period) {
                $selected = $item;
            }
            $historyRows[] = $item;
            $previousQty = $closing;
        }
        $historyRows = array_reverse($historyRows);

        if ($selected === null) {
            $selected = $historyRows[0];
            $period = $selected['period'];
        }

        $monthStart = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth()->toDateString();
        $monthEnd = Carbon::createFromFormat('Y-m-d', $period.'-01')->endOfMonth()->toDateString();

        $outbounds = DB::table('stock_outbound_lines')
            ->where('source', $source)
            ->where('part_code', $partCode)
            ->whereRaw('COALESCE(doc_date, invoice_date) BETWEEN ? AND ?', [$monthStart, $monthEnd])
            ->orderByRaw('COALESCE(doc_date, invoice_date) DESC')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $partLabel = $selected['description'] ?: $partCode;

        return view('stock-movement.part', [
            'source' => $source,
            'period' => $period,
            'warehouse' => $warehouse,
            'partCode' => $partCode,
            'partLabel' => $partLabel,
            'selected' => $selected,
            'historyRows' => $historyRows,
            'outbounds' => $outbounds,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
        ]);
    }
}
