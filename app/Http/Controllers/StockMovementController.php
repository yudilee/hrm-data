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

        $importedMonths = $periods->count();

        $previousPeriod = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->where('period', '<', $period)
            ->max('period') ?: null;

        $activePeriods = $previousPeriod !== null ? [$previousPeriod, $period] : [$period];

        $warehouses = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->whereIn('period', $activePeriods)
            ->select('warehouse')->distinct()->orderBy('warehouse')->pluck('warehouse');

        $warehouse = (string) $request->query('warehouse', '');
        if ($warehouse === '' || ! $warehouses->contains($warehouse)) {
            $warehouse = '';
        }

        $search = trim((string) $request->query('search', ''));

        $applyFilters = function ($query) use ($source, $activePeriods, $warehouse, $search) {
            $query->where('source', $source)->whereIn('period', $activePeriods);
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

        $summarySelect = $previousPeriod !== null
            ? 'COALESCE(SUM(CASE WHEN period = ? THEN qty ELSE 0 END), 0) as opening_sum, '
              .'COALESCE(SUM(CASE WHEN period = ? THEN qty ELSE 0 END), 0) as closing_sum, '
              .'COALESCE(SUM(CASE WHEN period = ? THEN qty * cost_price ELSE 0 END), 0) as value_sum'
            : '0 as opening_sum, '
              .'COALESCE(SUM(CASE WHEN period = ? THEN qty ELSE 0 END), 0) as closing_sum, '
              .'COALESCE(SUM(CASE WHEN period = ? THEN qty * cost_price ELSE 0 END), 0) as value_sum';
        $summaryBindings = $previousPeriod !== null
            ? [$previousPeriod, $period, $period]
            : [$period, $period];

        $summaryRow = $applyFilters(DB::table('stock_monthly_balances'))
            ->selectRaw($summarySelect, $summaryBindings)
            ->first();

        $rowSelect = $previousPeriod !== null
            ? 'warehouse, part_code, '
              .'COALESCE(MAX(CASE WHEN period = ? THEN description END), MAX(description)) as part_description, '
              .'SUM(CASE WHEN period = ? THEN qty ELSE 0 END) as opening_qty, '
              .'SUM(CASE WHEN period = ? THEN qty ELSE 0 END) as closing_qty, '
              .'SUM(CASE WHEN period = ? THEN qty ELSE 0 END) - SUM(CASE WHEN period = ? THEN qty ELSE 0 END) as movement_qty, '
              .'COALESCE(MAX(CASE WHEN period = ? THEN cost_price END), MAX(cost_price), 0) as cost_price, '
              .'SUM(CASE WHEN period = ? THEN qty * cost_price ELSE 0 END) as stock_value'
            : 'warehouse, part_code, '
              .'COALESCE(MAX(CASE WHEN period = ? THEN description END), MAX(description)) as part_description, '
              .'0 as opening_qty, '
              .'SUM(CASE WHEN period = ? THEN qty ELSE 0 END) as closing_qty, '
              .'SUM(CASE WHEN period = ? THEN qty ELSE 0 END) as movement_qty, '
              .'COALESCE(MAX(CASE WHEN period = ? THEN cost_price END), MAX(cost_price), 0) as cost_price, '
              .'SUM(CASE WHEN period = ? THEN qty * cost_price ELSE 0 END) as stock_value';
        $rowBindings = $previousPeriod !== null
            ? [$period, $previousPeriod, $period, $period, $previousPeriod, $period, $period]
            : [$period, $period, $period, $period, $period];

        $balances = $applyFilters(DB::table('stock_monthly_balances'))
            ->selectRaw($rowSelect, $rowBindings)
            ->groupBy('warehouse', 'part_code')
            ->orderBy('part_description')
            ->orderBy('part_code')
            ->orderBy('warehouse')
            ->paginate(50)
            ->withQueryString();

        $balances->setCollection($balances->getCollection()->map(function ($row) {
            $row->description = $row->part_description;
            $row->opening_qty = (float) $row->opening_qty;
            $row->closing_qty = (float) $row->closing_qty;
            $row->qty = $row->closing_qty;
            $row->movement_qty = (float) $row->movement_qty;
            $row->cost_price = (float) $row->cost_price;
            $row->stock_value = (float) $row->stock_value;

            return $row;
        }));

        $openingQty = (float) ($summaryRow->opening_sum ?? 0);
        $closingQty = (float) ($summaryRow->closing_sum ?? 0);
        $summary = [
            'parts' => (int) $balances->total(),
            'opening_qty' => $openingQty,
            'movement_qty' => $closingQty - $openingQty,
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

        $sourcePeriods = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->select('period')->distinct()->orderBy('period')->pluck('period')
            ->values()->all();

        $byPeriod = DB::table('stock_monthly_balances')
            ->where('source', $source)
            ->where('warehouse', $warehouse)
            ->where('part_code', $partCode)
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        if ($byPeriod->isEmpty()) {
            abort(404);
        }

        $fallbackDescription = $byPeriod->sortByDesc('period')->first()->description ?? null;

        $historyRows = [];
        $selected = null;
        foreach ($sourcePeriods as $idx => $p) {
            $prevSourcePeriod = $idx > 0 ? $sourcePeriods[$idx - 1] : null;
            $curRow = $byPeriod->get($p);
            $prevRow = $prevSourcePeriod !== null ? $byPeriod->get($prevSourcePeriod) : null;

            if ($curRow === null && $prevRow === null && $p !== $period) {
                continue;
            }

            $opening = $prevRow !== null ? (float) $prevRow->qty : 0.0;
            $closing = $curRow !== null ? (float) $curRow->qty : 0.0;
            $costPrice = $curRow !== null
                ? (float) $curRow->cost_price
                : ($prevRow !== null ? (float) $prevRow->cost_price : 0.0);
            $salePrice = $curRow !== null
                ? (float) $curRow->sale_price
                : ($prevRow !== null ? (float) $prevRow->sale_price : 0.0);

            $item = [
                'period' => $p,
                'period_label' => Carbon::createFromFormat('Y-m-d', $p.'-01')->format('M Y'),
                'opening_qty' => $opening,
                'movement_qty' => $closing - $opening,
                'closing_qty' => $closing,
                'cost_price' => $costPrice,
                'sale_price' => $salePrice,
                'stock_value' => $closing * $costPrice,
                'description' => ($curRow->description ?? null) ?: ($prevRow->description ?? null) ?: $fallbackDescription,
            ];
            if ($p === $period) {
                $selected = $item;
            }
            $historyRows[] = $item;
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
            ->where('period', $period)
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
