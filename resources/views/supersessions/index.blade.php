@extends('layouts.app')

@section('title', 'Part Supersessions (CV & PC) - HRM Master Data Hub')

@section('breadcrumb')
    <x-ui.breadcrumb :items="[['label' => 'Part Supersessions']]" />
@endsection

@section('content')
@php $isAdmin = auth()->check() && auth()->user()->role === 'admin'; @endphp
<div class="space-y-6" x-data="supersessionApp()">

    {{-- Hero / Search Card --}}
    <div class="rounded-2xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm overflow-hidden">
        <div class="h-1 bg-gradient-to-r from-[#003D43] via-[#00757C] to-[#00A1AA]"></div>
        <div class="p-6 sm:p-8">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
                <div>
                    <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-widest bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] border border-[#00A1AA]/25 mb-2">
                        CV (DCVI) &amp; PC (IIDI) Reference Catalog &bull; Active
                    </div>
                    <h1 class="text-2xl font-black text-[#003D43] dark:text-white tracking-tight">Part Supersession Lookup</h1>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Check full forward &amp; backward replacement chains, C-codes, and interchangeable families for Odoo stock checks &amp; PO warnings.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <div class="rounded-xl bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] px-3.5 py-2 text-right">
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">CV (DCVI)</div>
                        <div class="text-base font-black font-mono text-[#003D43] dark:text-white">{{ number_format($stats['cv_count']) }}</div>
                    </div>
                    <div class="rounded-xl bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] px-3.5 py-2 text-right">
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">PC (IIDI)</div>
                        <div class="text-base font-black font-mono text-[#00757C] dark:text-[#4DD8E0]">{{ number_format($stats['pc_count']) }}</div>
                    </div>
                    <div class="rounded-xl bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] px-3.5 py-2 text-right">
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">C-Codes</div>
                        <div class="text-base font-black font-mono text-[#003D43] dark:text-white">{{ number_format($stats['c_codes']) }}</div>
                    </div>
                </div>
            </div>

            <form method="GET" action="{{ route('supersessions.search') }}" class="flex flex-col sm:flex-row gap-3 relative" data-no-loading>
                <div class="relative flex-grow">
                    <input
                        type="text"
                        name="part_number"
                        value="{{ $query }}"
                        x-model="input"
                        @input.debounce.250ms="fetchSuggestions()"
                        @keydown.escape="suggestions = []"
                        autocomplete="off"
                        placeholder="Enter part number (e.g. A4001840202) or multiple separated by commas/spaces..."
                        class="w-full rounded-xl py-3.5 pl-4 pr-4 font-mono uppercase text-sm sm:text-base bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white placeholder:normal-case placeholder:font-sans placeholder:text-slate-400 focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/25 outline-none"
                    >
                    <ul x-show="suggestions.length > 0" x-cloak @click.outside="suggestions = []"
                        class="absolute left-0 right-0 mt-1.5 z-30 rounded-xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-xl overflow-hidden divide-y divide-[#DCE7E9]/60 dark:divide-[#2D3238]">
                        <template x-for="pn in suggestions" :key="pn">
                            <li>
                                <button type="button" @click="input = pn; suggestions = []; $el.closest('form').submit()"
                                    class="w-full text-left px-4 py-2.5 text-sm font-mono font-bold text-[#003D43] dark:text-[#4DD8E0] hover:bg-[#E6F6F7] dark:hover:bg-[#00A1AA]/15 cursor-pointer"
                                    x-text="pn"></button>
                            </li>
                        </template>
                    </ul>
                </div>
                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#00A1AA] hover:bg-[#008C94] px-7 py-3.5 text-sm font-bold text-white shadow-lg shadow-[#00A1AA]/25 transition-all cursor-pointer shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    Lookup PN
                </button>
            </form>

            @if(!empty($history))
                <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-bold text-slate-400 uppercase tracking-wider">Recent:</span>
                    @foreach($history as $h)
                        <a href="{{ route('supersessions.search', ['part_number' => $h]) }}"
                            class="px-2.5 py-1 rounded-lg font-mono font-bold bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-[#003D43] dark:text-[#4DD8E0] hover:border-[#00A1AA] transition-colors">
                            {{ $h }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Single Result --}}
    @if($results)
        <div class="rounded-2xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm p-6 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-[#DCE7E9] dark:border-[#2D3238]">
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="font-mono text-2xl font-black text-[#003D43] dark:text-white">{{ $results['requested_pn'] }}</span>
                        @if($results['matched_as'] === 'prefix_normalized')
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                Matched as {{ $results['resolved_pn'] }} (prefix stripped)
                            </span>
                        @endif
                        @if(!empty($results['catalog']))
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $results['catalog'] }}</span>
                        @endif
                        @if(!$results['found'])
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">Not Found</span>
                        @elseif($results['is_latest'])
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Latest Generation</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-[#E6F6F7] text-[#003D43] dark:bg-[#00A1AA]/25 dark:text-[#4DD8E0] border border-[#00A1AA]/30">Superseded &rarr; {{ $results['latest_pn'] }}</span>
                        @endif
                    </div>
                    <p class="text-sm text-slate-600 dark:text-slate-300 mt-1">{{ $results['latest_status_description'] }}</p>
                </div>
                @if($results['found'])
                    <a href="{{ route('supersessions.export', ['part_number' => $results['requested_pn']]) }}" data-no-loading
                        class="inline-flex items-center gap-2 rounded-xl bg-[#00757C] hover:bg-[#005B63] text-white px-4 py-2 text-xs font-bold transition-colors shrink-0">
                        Export Family CSV
                    </a>
                @endif
            </div>

            @if($results['found'])
                {{-- Chain Visualization --}}
                <div>
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-3">Supersession Chain &amp; Current Position</h2>
                    <div class="flex flex-wrap items-center gap-2.5">
                        @foreach($results['predecessors'] as $pred)
                            <a href="{{ route('supersessions.search', ['part_number' => $pred]) }}"
                                class="rounded-xl px-3.5 py-2.5 border bg-slate-50 dark:bg-[#0C1819] text-slate-600 dark:text-slate-300 border-[#DCE7E9] dark:border-[#2D3238] hover:border-[#00A1AA] transition-colors">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Predecessor</div>
                                <div class="font-mono text-xs font-bold mt-0.5">{{ $pred }}</div>
                            </a>
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        @endforeach
                        @foreach($results['chain'] as $idx => $node)
                            @php
                                $isCurrent = ($idx === 0);
                                $isLast = ($idx === count($results['chain']) - 1);
                            @endphp
                            <div class="rounded-xl px-4 py-3 border-2 {{ $isCurrent ? 'bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-white border-[#00A1AA]' : ($isLast ? 'bg-[#003D43] text-white border-[#003D43]' : 'bg-[#F4F8F9] dark:bg-[#001112] text-[#003D43] dark:text-white border-[#DCE7E9] dark:border-[#2D3238]') }}">
                                <div class="text-[10px] font-bold uppercase tracking-wider {{ $isCurrent ? 'text-[#00757C] dark:text-[#4DD8E0]' : ($isLast ? 'text-[#4DD8E0]' : 'text-slate-400') }}">
                                    {{ $isCurrent ? '★ Current Position' : ('Step ' . $idx) }}
                                    @if($node['code']) &bull; {{ $node['code'] }} @endif
                                    @if($isLast && $results['found']) &bull; Latest @endif
                                </div>
                                <div class="font-mono text-sm font-black mt-0.5">{{ $node['part'] }}</div>
                                @if($node['qty0'] || $node['qty1'])
                                    <div class="text-[10px] mt-0.5 opacity-80">Qty {{ $node['qty0'] ?? 1 }} &rarr; {{ $node['qty1'] ?? 1 }}</div>
                                @endif
                            </div>
                            @if(!$isLast)
                                <svg class="w-5 h-5 text-[#00A1AA] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                            @endif
                        @endforeach
                    </div>
                </div>

                {{-- Full Family Table --}}
                <div>
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-3">
                        Interchangeable Part Family ({{ count($results['family']) }} parts)
                    </h2>
                    <div class="overflow-x-auto rounded-xl border border-[#DCE7E9] dark:border-[#2D3238]">
                        <table class="w-full text-sm">
                            <thead class="bg-[#F4F8F9] dark:bg-[#0C1819] text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 text-left">Part Number</th>
                                    <th class="px-4 py-3 text-left">Relation</th>
                                    <th class="px-4 py-3 text-left">C-Code</th>
                                    <th class="px-4 py-3 text-left">Interchangeability</th>
                                    <th class="px-4 py-3 text-center">Qty Ratio</th>
                                    <th class="px-4 py-3 text-center">Stock Fallback</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#DCE7E9]/60 dark:divide-[#2D3238]">
                                @foreach($results['family'] as $member)
                                    <tr class="hover:bg-[#E6F6F7]/30 dark:hover:bg-[#00A1AA]/10">
                                        <td class="px-4 py-3 font-mono font-bold text-[#003D43] dark:text-[#4DD8E0]">
                                            <a href="{{ route('supersessions.search', ['part_number' => $member['part']]) }}" class="hover:underline">{{ $member['part'] }}</a>
                                        </td>
                                        <td class="px-4 py-3 uppercase text-[11px] font-bold text-slate-600 dark:text-slate-300">{{ $member['relation'] }}</td>
                                        <td class="px-4 py-3 font-mono text-xs">{{ $member['c_code'] ?: '—' }}</td>
                                        <td class="px-4 py-3 text-xs">{{ str_replace('_', ' ', ucfirst($member['interchangeability'])) }}</td>
                                        <td class="px-4 py-3 text-center font-mono text-xs">
                                            {{ ($member['qty0'] || $member['qty1']) ? (($member['qty0'] ?? 1) . ' : ' . ($member['qty1'] ?? 1)) : '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            @if($member['can_substitute_for_stock'])
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Eligible</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">No</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Batch Results --}}
    @if($batchResults)
        <div class="rounded-2xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-[#F4F8F9] dark:bg-[#0C1819] border-b border-[#DCE7E9] dark:border-[#2D3238]">
                <h2 class="text-sm font-black text-[#003D43] dark:text-white">Batch Lookup Results ({{ count($batchResults) }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 border-b border-[#DCE7E9] dark:border-[#2D3238]">
                        <tr>
                            <th class="px-5 py-3 text-left">Requested PN</th>
                            <th class="px-5 py-3 text-left">Latest PN</th>
                            <th class="px-5 py-3 text-left">C-Code</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-center">Family Size</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#DCE7E9]/60 dark:divide-[#2D3238]">
                        @foreach($batchResults as $row)
                            <tr class="hover:bg-[#E6F6F7]/30 dark:hover:bg-[#00A1AA]/10">
                                <td class="px-5 py-3 font-mono font-bold text-[#003D43] dark:text-white">
                                    <a href="{{ route('supersessions.search', ['part_number' => $row['requested_pn']]) }}" class="hover:underline">{{ $row['requested_pn'] }}</a>
                                </td>
                                <td class="px-5 py-3 font-mono font-bold text-[#00757C] dark:text-[#4DD8E0]">{{ $row['latest_pn'] }}</td>
                                <td class="px-5 py-3 font-mono text-xs">{{ $row['latest_c_code'] ?: '—' }}</td>
                                <td class="px-5 py-3 text-xs">{{ $row['found'] ? ($row['is_latest'] ? 'Latest' : 'Superseded') : 'Not Found' }}</td>
                                <td class="px-5 py-3 text-center font-mono text-xs">{{ count($row['family']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Admin-Only XLSB Import Card --}}
    @if($isAdmin)
        <div class="rounded-2xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                <div>
                    <h2 class="text-base font-black text-[#003D43] dark:text-white">Update CV (DCVI) or PC (IIDI) Supersede Master (.xlsb)</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Auto-detects CV (<code>MAIN</code> sheet) vs PC (<code>Database</code> sheet). Replacing one catalog keeps the other untouched. Allowed while Pre-Odoo Archive is frozen.
                    </p>
                </div>
            </div>
            <form @submit.prevent="uploadWorkbook($event.target)" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <input type="file" name="excel_file" accept=".xlsb,.xlsx,.xls" required
                    class="flex-grow text-xs text-slate-600 dark:text-slate-300 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#E6F6F7] file:text-[#003D43] hover:file:bg-[#00A1AA] hover:file:text-white">
                <button type="submit" :disabled="uploading"
                    class="px-5 py-2.5 rounded-xl bg-[#003D43] hover:bg-[#002B30] disabled:opacity-60 text-white text-xs font-bold transition-colors cursor-pointer whitespace-nowrap">
                    <span x-show="!uploading">Upload &amp; Queue Import</span>
                    <span x-show="uploading">Uploading...</span>
                </button>
            </form>
            <div x-show="importMessage" x-cloak class="mt-4">
                <div class="flex items-center justify-between text-xs font-semibold text-[#003D43] dark:text-[#4DD8E0] mb-1.5">
                    <span x-text="importMessage"></span>
                    <span class="font-mono" x-text="importProgress + '%'"></span>
                </div>
                <div class="h-2 rounded-full bg-[#E6F6F7] dark:bg-[#001112] overflow-hidden">
                    <div class="h-full bg-[#00A1AA] transition-all duration-300" :style="'width: ' + importProgress + '%'"></div>
                </div>
            </div>
        </div>
    @endif
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('supersessionApp', () => ({
        input: @json($query),
        suggestions: [],
        uploading: false,
        importProgress: @json($importProgress['progress'] ?? 0),
        importMessage: @json($importProgress['message'] ?? ''),
        pollTimer: null,

        init() {
            @if(($importProgress['status'] ?? '') === 'running')
                this.startPolling();
            @endif
        },

        async fetchSuggestions() {
            const q = (this.input || '').trim();
            if (q.length < 2 || /[\s,]/.test(q)) {
                this.suggestions = [];
                return;
            }
            try {
                const res = await fetch(`{{ route('supersessions.autocomplete') }}?q=${encodeURIComponent(q)}`);
                this.suggestions = await res.json();
            } catch (e) {
                this.suggestions = [];
            }
        },

        async uploadWorkbook(form) {
            this.uploading = true;
            try {
                const fd = new FormData(form);
                const res = await fetch(`{{ route('supersessions.import') }}`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Upload failed.');
                this.importProgress = 5;
                this.importMessage = data.message || 'Queued for import...';
                this.startPolling();
            } catch (e) {
                this.importMessage = 'Error: ' + e.message;
                this.importProgress = 0;
            } finally {
                this.uploading = false;
            }
        },

        startPolling() {
            if (this.pollTimer) clearInterval(this.pollTimer);
            this.pollTimer = setInterval(async () => {
                try {
                    const res = await fetch(`{{ route('supersessions.import.progress') }}`);
                    const data = await res.json();
                    this.importProgress = data.progress ?? 0;
                    this.importMessage = data.message ?? '';
                    if (data.status === 'completed' || data.status === 'failed' || this.importProgress >= 100) {
                        clearInterval(this.pollTimer);
                        this.pollTimer = null;
                    }
                } catch (e) {}
            }, 3000);
        }
    }));
});
</script>
@endpush
@endsection
