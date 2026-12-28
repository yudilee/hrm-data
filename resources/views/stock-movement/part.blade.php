@extends('layouts.app')

@section('title', 'Stock Movement — '.$partCode)

@section('breadcrumb')
<x-ui.breadcrumb :items="[['label' => 'Stock Movement', 'url' => route('stock-movement.index', ['source' => $source, 'period' => $period, 'warehouse' => $warehouse])], ['label' => $partCode]]" />
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-black text-[#003D43] dark:text-white">{{ $partLabel }}</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 font-mono">
                {{ $partCode }} · {{ $source }} · Gudang {{ $warehouse ?: '-' }} · {{ $selected['period_label'] }} ({{ $period }})
            </p>
        </div>
        <a href="{{ route('stock-movement.index', ['source' => $source, 'period' => $period, 'warehouse' => $warehouse]) }}"
            class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-bold bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-700 dark:text-slate-200 hover:bg-[#E6F6F7] dark:hover:bg-white/5 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Back to Stock Movement
        </a>
    </div>

    {{-- Period summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Opening</p>
            <p class="mt-1.5 text-xl font-black font-mono text-slate-800 dark:text-slate-100">{{ number_format($selected['opening_qty'], 2, ',', '.') }}</p>
        </div>
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Movement</p>
            <p class="mt-1.5 text-xl font-black font-mono {{ $selected['movement_qty'] < 0 ? 'text-rose-600 dark:text-rose-400' : ($selected['movement_qty'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400') }}">
                {{ $selected['movement_qty'] > 0 ? '+' : '' }}{{ number_format($selected['movement_qty'], 2, ',', '.') }}
            </p>
        </div>
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Closing</p>
            <p class="mt-1.5 text-xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($selected['closing_qty'], 2, ',', '.') }}</p>
        </div>
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Cost / Unit</p>
            <p class="mt-1.5 text-xl font-black font-mono text-slate-800 dark:text-slate-100">{{ number_format($selected['cost_price'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sale Price</p>
            <p class="mt-1.5 text-xl font-black font-mono text-slate-800 dark:text-slate-100">{{ number_format($selected['sale_price'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Stock Value</p>
            <p class="mt-1.5 text-xl font-black font-mono text-[#003D43] dark:text-white">Rp {{ number_format($selected['stock_value'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Outbound documents --}}
    <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden shadow-xs">
        <div class="px-4 py-3 border-b border-[#DCE7E9] dark:border-[#2D3238] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-black text-[#003D43] dark:text-white">Outbound Documents — {{ $selected['period_label'] }}</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">DMS <span class="font-mono">etd250</span> part invoice lines ({{ $monthStart }} s/d {{ $monthEnd }}). Branch-wide (<span class="font-mono">{{ $source }}</span>) — <span class="font-mono">etd250</span> does not store Gudang AL.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left text-slate-700 dark:text-slate-300">
                <thead class="text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-[#F4F8F9] dark:bg-[#001112]/50">
                    <tr>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Date</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Invoice</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">WIP</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Voucher</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Qty</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Price</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Disc %</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Net Sales</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">FIFO Cost</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#DCE7E9] dark:divide-[#2D3238]">
                    @forelse($outbounds as $out)
                        @php
                            $date = $out->doc_date ?: $out->invoice_date;
                            $netSales = (float) $out->qty * (float) $out->price_unit * (1 - ((float) $out->discount / 100));
                        @endphp
                        <tr class="hover:bg-[#E6F6F7]/50 dark:hover:bg-[#00A1AA]/10">
                            <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $date ? \Carbon\Carbon::parse($date)->format('d/m/Y') : '-' }}</td>
                            <td class="px-3 py-2 font-mono font-bold text-[#003D43] dark:text-[#4DD8E0] whitespace-nowrap">{{ $out->invoice_no ?: '-' }}</td>
                            <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $out->job_no ?: '-' }}</td>
                            <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $out->voucher_no ?: '-' }}</td>
                            <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap {{ (float) $out->qty < 0 ? 'text-rose-600 dark:text-rose-400' : '' }}">{{ number_format((float) $out->qty, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format((float) $out->price_unit, 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format((float) $out->discount, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($netSales, 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format((float) $out->fifo_cost, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-8 text-center text-slate-400 dark:text-slate-500">No outbound lines for this part in {{ $selected['period_label'] }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($outbounds->hasPages())
            <div class="px-4 py-3 border-t border-[#DCE7E9] dark:border-[#2D3238]">{{ $outbounds->links() }}</div>
        @endif
    </div>

    {{-- Monthly history --}}
    <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden shadow-xs">
        <div class="px-4 py-3 border-b border-[#DCE7E9] dark:border-[#2D3238]">
            <h3 class="text-sm font-black text-[#003D43] dark:text-white">Monthly Balance History</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">All imported DMS monthly closing balances for this part + warehouse.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left text-slate-700 dark:text-slate-300">
                <thead class="text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-[#F4F8F9] dark:bg-[#001112]/50">
                    <tr>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Period</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Opening</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Movement</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Closing</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Unit Cost</th>
                        <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Stock Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#DCE7E9] dark:divide-[#2D3238]">
                    @foreach($historyRows as $h)
                        @php
                            $historyUrl = route('stock-movement.part', ['source' => $source, 'period' => $h['period'], 'warehouse' => $warehouse, 'part_code' => $partCode]);
                        @endphp
                        <tr class="cursor-pointer transition-colors {{ $h['period'] === $selected['period'] ? 'bg-[#E6F6F7] dark:bg-[#00A1AA]/15' : 'hover:bg-[#E6F6F7]/40 dark:hover:bg-[#00A1AA]/10' }}"
                            onclick="window.location='{{ $historyUrl }}'">
                            <td class="px-3 py-2 font-mono font-bold whitespace-nowrap text-[#003D43] dark:text-[#4DD8E0]">
                                <a href="{{ $historyUrl }}" onclick="event.stopPropagation()">{{ $h['period_label'] }} <span class="font-normal text-slate-400">({{ $h['period'] }})</span></a>
                            </td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($h['opening_qty'], 2, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap {{ $h['movement_qty'] < 0 ? 'text-rose-600 dark:text-rose-400' : ($h['movement_qty'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400') }}">
                                {{ $h['movement_qty'] > 0 ? '+' : '' }}{{ number_format($h['movement_qty'], 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap">{{ number_format($h['closing_qty'], 2, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($h['cost_price'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($h['stock_value'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
