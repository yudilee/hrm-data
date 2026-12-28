@extends('layouts.app')

@section('title', 'Stock Movement')

@section('breadcrumb')
<x-ui.breadcrumb :items="[['label' => 'Stock Movement']]" />
@endsection

@section('content')
<div class="space-y-4">

    {{-- Filter --}}
    <div class="bg-white dark:bg-[#1A1D20] rounded-2xl shadow-xs border border-[#DCE7E9] dark:border-[#2D3238] p-4 sm:p-5">
        <form method="GET" action="{{ route('stock-movement.index') }}" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label for="source" class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Source</label>
                    <select id="source" name="source" onchange="this.form.submit()"
                        class="w-full bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white text-sm rounded-xl focus:ring-2 focus:ring-[#00A1AA] focus:border-[#00A1AA] block p-2.5">
                        @foreach($sources as $s)
                            <option value="{{ $s }}" @selected($s === $source)>{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="period" class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Period</label>
                    <select id="period" name="period" onchange="this.form.submit()"
                        class="w-full bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white text-sm rounded-xl focus:ring-2 focus:ring-[#00A1AA] focus:border-[#00A1AA] block p-2.5">
                        @foreach($periods as $p)
                            <option value="{{ $p }}" @selected($p === $period)>
                                {{ \Carbon\Carbon::createFromFormat('Y-m-d', $p.'-01')->format('M Y') }} ({{ $p }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="warehouse" class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Warehouse</label>
                    <select id="warehouse" name="warehouse" onchange="this.form.submit()"
                        class="w-full bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white text-sm rounded-xl focus:ring-2 focus:ring-[#00A1AA] focus:border-[#00A1AA] block p-2.5">
                        <option value="">All warehouses</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w }}" @selected($w === $warehouse)>Gudang {{ $w }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-4">
                    <label for="search" class="block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">Part / Description</label>
                    <input id="search" type="text" name="search" value="{{ $search }}"
                        placeholder="Cari part number atau deskripsi..."
                        class="w-full bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white text-sm rounded-xl focus:ring-2 focus:ring-[#00A1AA] focus:border-[#00A1AA] block p-2.5">
                </div>
                <div class="lg:col-span-2 flex items-center gap-2">
                    <button type="submit"
                        class="flex-1 text-white bg-[#00A1AA] hover:bg-[#008C94] focus:ring-4 focus:ring-[#00A1AA]/30 font-bold rounded-xl text-sm px-4 py-2.5 transition-colors">
                        Filter
                    </button>
                    <a href="{{ route('stock-movement.index') }}" title="Reset filter"
                        class="px-3 py-2.5 rounded-xl border border-[#DCE7E9] dark:border-[#2D3238] text-slate-500 dark:text-slate-300 hover:bg-[#E6F6F7] dark:hover:bg-white/5 text-sm font-bold">Reset</a>
                </div>
            </div>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                Source: FoxPro DMS stock archive — monthly closing stock <span class="font-mono">etstYYMM</span> and outbound detail <span class="font-mono">etd250</span>.
                Movement = closing qty this period − closing qty previous period. Stock value = closing qty × cost price.
            </p>
        </form>
    </div>

    @if($sources->isEmpty())
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-10 text-center">
            <div class="mx-auto w-12 h-12 rounded-xl bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#00A1AA] flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <h3 class="mt-3 text-sm font-black text-[#003D43] dark:text-white">No stock archive data imported yet</h3>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Import DMS stock archive (etstYYMM + etd250) to show monthly stock movement here.</p>
        </div>
    @else
        {{-- Summary cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Parts Listed</p>
                <p class="mt-1.5 text-2xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($summary['parts']) }}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ $source }} · {{ $periodLabel }}</p>
            </div>
            <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Opening Qty</p>
                <p class="mt-1.5 text-2xl font-black font-mono text-slate-800 dark:text-slate-100">{{ number_format($summary['opening_qty'], 2, ',', '.') }}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">Previous period: {{ $previousPeriod ?: '—' }}</p>
            </div>
            <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Net Movement</p>
                <p class="mt-1.5 text-2xl font-black font-mono {{ $summary['movement_qty'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    {{ $summary['movement_qty'] > 0 ? '+' : '' }}{{ number_format($summary['movement_qty'], 2, ',', '.') }}
                </p>
                <p class="mt-0.5 text-[11px] text-slate-500">Closing − opening</p>
            </div>
            <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Closing Qty</p>
                <p class="mt-1.5 text-2xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($summary['closing_qty'], 2, ',', '.') }}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ $importedMonths }} month(s) imported</p>
            </div>
            <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-4 shadow-xs">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Stock Value</p>
                <p class="mt-1.5 text-2xl font-black font-mono text-[#003D43] dark:text-white">Rp {{ number_format($summary['closing_value'], 0, ',', '.') }}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">Closing qty × cost price</p>
            </div>
        </div>

        {{-- Balance table --}}
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden shadow-xs">
            <div class="px-4 py-3 border-b border-[#DCE7E9] dark:border-[#2D3238] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-black text-[#003D43] dark:text-white">Monthly Stock Movement</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $source }} — {{ $periodLabel }}@if($warehouse !== '') · Gudang {{ $warehouse }}@endif @if($search !== '') · filter "{{ $search }}"@endif</p>
                </div>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#003D43] dark:text-[#4DD8E0]">
                    Pre-Odoo Archive
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left text-slate-700 dark:text-slate-300">
                    <thead class="text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-[#F4F8F9] dark:bg-[#001112]/50">
                        <tr>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Part No.</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Description</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238]">Gudang</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Opening</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Movement</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Closing</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Unit Cost</th>
                            <th class="px-3 py-2.5 border-b border-[#DCE7E9] dark:border-[#2D3238] text-right">Stock Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#DCE7E9] dark:divide-[#2D3238]">
                        @forelse($balances as $row)
                            @php
                                $detailUrl = route('stock-movement.part', ['source' => $source, 'period' => $period, 'warehouse' => $row->warehouse, 'part_code' => $row->part_code]);
                            @endphp
                            <tr class="hover:bg-[#E6F6F7]/60 dark:hover:bg-[#00A1AA]/10 cursor-pointer transition-colors"
                                onclick="window.location='{{ $detailUrl }}'">
                                <td class="px-3 py-2 font-mono font-bold text-[#003D43] dark:text-[#4DD8E0] whitespace-nowrap">
                                    <a href="{{ $detailUrl }}" onclick="event.stopPropagation()">{{ $row->part_code }}</a>
                                </td>
                                <td class="px-3 py-2 min-w-[260px] max-w-md truncate" title="{{ $row->description }}">{{ $row->description }}</td>
                                <td class="px-3 py-2 font-mono">{{ $row->warehouse ?: '-' }}</td>
                                <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($row->opening_qty, 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap {{ $row->movement_qty < 0 ? 'text-rose-600 dark:text-rose-400' : ($row->movement_qty > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400') }}">
                                    {{ $row->movement_qty > 0 ? '+' : '' }}{{ number_format($row->movement_qty, 2, ',', '.') }}
                                </td>
                                <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap {{ $row->closing_qty == 0 ? 'text-slate-400 dark:text-slate-500' : '' }}">{{ number_format($row->closing_qty, 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($row->cost_price, 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ number_format($row->stock_value, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-10 text-center text-slate-400 dark:text-slate-500">
                                    No stock rows match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($balances->hasPages())
                <div class="px-4 py-3 border-t border-[#DCE7E9] dark:border-[#2D3238]">
                    {{ $balances->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
