@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Pre-Odoo Archive & Integration Health')

@section('content')
@php
    $totals = $overview['totals'];
    $archive = $overview['archive'];
    $branches = $overview['branches'];
    $apiPulse = $overview['api_pulse'];
    $backups = $overview['backups'];
    $schedule = $overview['schedule'];
    $latestBackup = $backups[0] ?? null;
    $isAdmin = auth()->check() && auth()->user()->role === 'admin';
    $dataAsOf = $archive['max_date'] ?: $archive['archive_end_date'];
    $dataAsOfLabel = $dataAsOf ? \Carbon\Carbon::parse($dataAsOf)->format('d M Y') : '31 Oct 2026';
    $cutoverLabel = \Carbon\Carbon::parse($archive['cutover_date'])->format('d M Y');
@endphp

<div class="space-y-6">
    {{-- Executive Hero Banner (Control Tower Teal Gradient + MRFS CTA layout) --}}
    <div class="hero-hartono rounded-2xl p-6 sm:p-7 text-white shadow-lg border-b-4 border-[#003D43]">
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
            <div>
                <div class="text-[11px] font-extrabold uppercase tracking-widest text-[#B8F0F3]">
                    PT Hartono Raya Motor Group &bull; Pre-Odoo Archive
                </div>
                <h2 class="mt-1.5 text-2xl sm:text-3xl font-black tracking-tight text-white">
                    Welcome back, {{ auth()->user()->name }}
                </h2>
                <p class="mt-1.5 text-sm text-white/90">
                    <span class="font-semibold">{{ auth()->user()->getRoleDisplayName() }}</span>
                    &bull; Data as of <strong class="font-mono text-white">{{ $dataAsOfLabel }}</strong>
                    &bull; Odoo cutover <strong class="font-mono text-white">{{ $cutoverLabel }}</strong>
                </p>
            </div>
            <div class="flex flex-wrap gap-2.5">
                <a href="{{ route('service-history.index') }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-white text-[#003D43] px-4 py-2.5 text-sm font-extrabold hover:bg-[#E6F6F7] transition shadow-sm btn-press">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Search Service History
                </a>
                <a href="{{ route('labour-search') }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#003D43]/75 hover:bg-[#003D43] border border-white/25 text-white px-4 py-2.5 text-sm font-bold transition btn-press">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    Lookup RTS Labour
                </a>
                <a href="{{ route('supersessions.index') }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-white/15 hover:bg-white/25 border border-white/30 text-white px-4 py-2.5 text-sm font-bold transition btn-press">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    Part Supersessions
                </a>
            </div>
        </div>
    </div>

    {{-- 6 Clickable Executive KPI Cards (Control Tower 4px top accent bar) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <a href="{{ route('service-history.index') }}"
            class="stat-card-accent hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Service Visits</p>
                    <p class="mt-2 text-3xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($totals['service_histories']) }}</p>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ number_format($totals['linked_histories']) }} linked &bull; {{ number_format($totals['unlinked_histories']) }} walk-in/unlinked
                    </p>
                </div>
                <span class="p-2.5 rounded-xl bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#00A1AA]">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
        </a>

        <a href="{{ route('master-vehicles.index') }}"
            class="stat-card-accent accent-cyan hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Master Vehicles</p>
                    <p class="mt-2 text-3xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($totals['vehicles']) }}</p>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Unique VIN / chassis records</p>
                </div>
                <span class="p-2.5 rounded-xl bg-cyan-50 dark:bg-cyan-950/50 text-cyan-600 dark:text-cyan-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1"/></svg>
                </span>
            </div>
        </a>

        <a href="{{ route('master-customers.index') }}"
            class="stat-card-accent accent-deep hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Master Customers</p>
                    <p class="mt-2 text-3xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($totals['customers']) }}</p>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Consolidated multi-branch contacts</p>
                </div>
                <span class="p-2.5 rounded-xl bg-[#003D43]/10 dark:bg-[#003D43]/40 text-[#003D43] dark:text-[#4DD8E0]">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </span>
            </div>
        </a>

        <a href="{{ route('labour-search') }}"
            class="stat-card-accent accent-emerald hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">RTS Labour Ops</p>
                    <p class="mt-2 text-3xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($totals['labour_codes']) }}</p>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ number_format($totals['custom_labour_codes'] ?? 0) }} custom &bull; {{ number_format($totals['supersessions'] ?? 0) }} supersessions
                    </p>
                </div>
                <span class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </span>
            </div>
        </a>

        <a href="{{ $isAdmin ? route('admin.api-logs.index') : route('user.api-tokens.index') }}"
            class="stat-card-accent {{ $apiPulse['errors_24h'] > 0 ? 'accent-amber' : 'accent-emerald' }} hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Odoo API (24h)</p>
                    <p class="mt-2 text-3xl font-black font-mono text-[#003D43] dark:text-white">{{ number_format($apiPulse['total_24h']) }}</p>
                    <p class="mt-1.5 text-xs">
                        @if($apiPulse['errors_24h'] > 0)
                            <span class="font-bold text-amber-600 dark:text-amber-400">{{ $apiPulse['errors_24h'] }} errors (4xx/5xx)</span>
                        @else
                            <span class="font-bold text-emerald-600 dark:text-emerald-400">0 errors &bull; Healthy</span>
                        @endif
                    </p>
                </div>
                <span class="p-2.5 rounded-xl {{ $apiPulse['errors_24h'] > 0 ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-600' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400' }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
            </div>
        </a>

        @if($isAdmin)
        <a href="{{ route('admin.backups.index') }}"
            class="stat-card-accent {{ $latestBackup ? 'accent-emerald' : 'accent-amber' }} hover-lift block bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
        @else
        <div class="stat-card-accent {{ $latestBackup ? 'accent-emerald' : 'accent-amber' }} bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
        @endif
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Latest Backup</p>
                    <p class="mt-2 text-2xl font-black text-[#003D43] dark:text-white">
                        {{ $latestBackup ? \Carbon\Carbon::parse($latestBackup['created_at'])->diffForHumans() : 'None yet' }}
                    </p>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                        @if($latestBackup)
                            {{ number_format($latestBackup['size'] / 1048576, 1) }} MB
                            @if($schedule && $schedule['enabled'])
                                &bull; Daily {{ $schedule['time'] }} UTC
                            @endif
                        @else
                            No backup recorded
                        @endif
                    </p>
                </div>
                <span class="p-2.5 rounded-xl {{ $latestBackup ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400' : 'bg-amber-50 dark:bg-amber-950/50 text-amber-600' }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </span>
            </div>
        @if($isAdmin)
        </a>
        @else
        </div>
        @endif
    </div>

    {{-- Branch Archive Coverage Portfolio (MRFS Brand Portfolio Grid) --}}
    <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="text-base font-black text-[#003D43] dark:text-white">Pre-Odoo Branch Coverage</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">FoxPro DMS archive across all covered Hartono branches (through {{ $dataAsOfLabel }}).</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#003D43] dark:text-[#4DD8E0]">
                {{ count($branches) }} DMS Sources
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            @foreach($branches as $b)
                <div class="rounded-xl border border-[#DCE7E9] dark:border-[#2D3238] bg-[#F4F8F9]/60 dark:bg-[#001112]/50 p-4 hover:border-[#00A1AA] transition-colors">
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-2 text-sm font-black text-[#003D43] dark:text-white">
                            <span class="w-2.5 h-2.5 rounded-full {{ str_ends_with($b['source'], 'CV') ? 'bg-amber-500' : 'bg-[#00A1AA]' }}"></span>
                            {{ $b['source'] }}
                        </span>
                        <span class="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-white dark:bg-[#1A1D20] text-slate-500 dark:text-slate-400 border border-[#DCE7E9] dark:border-[#2D3238]">
                            {{ str_ends_with($b['source'], 'CV') ? 'CV' : 'PC' }}
                        </span>
                    </div>
                    <p class="mt-2.5 text-2xl font-black font-mono text-slate-900 dark:text-white">{{ number_format($b['count']) }}</p>
                    <p class="mt-1 text-[11px] font-mono text-slate-500 dark:text-slate-400">
                        {{ $b['min_date'] ?: '-' }} &rarr; {{ $b['max_date'] ?: '-' }}
                    </p>
                </div>
            @endforeach

            {{-- Explicit Malili Out-of-Scope Notice --}}
            <div class="rounded-xl border border-dashed border-amber-400/70 dark:border-amber-600/50 bg-amber-50/50 dark:bg-amber-950/20 p-4">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-2 text-sm font-black text-amber-800 dark:text-amber-300">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                        Malili
                    </span>
                    <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300">Odoo-only</span>
                </div>
                <p class="mt-2.5 text-sm font-bold text-amber-900 dark:text-amber-200">No FoxPro Archive</p>
                <p class="mt-1 text-[11px] text-amber-700/90 dark:text-amber-300/80">Outside pre-Odoo scope (active in Odoo since Aug 2026).</p>
            </div>
        </div>
    </div>

    {{-- Two-Column Operations Panel (MRFS pattern) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Left: Recent API Activity --}}
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs flex flex-col">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-base font-black text-[#003D43] dark:text-white">Recent API Activity</h3>
                @if($isAdmin)
                <a href="{{ route('admin.api-logs.index') }}" class="text-xs font-bold text-[#00A1AA] hover:underline">View all &rarr;</a>
                @endif
            </div>
            @if(empty($apiPulse['recent_logs']))
                <p class="text-sm text-slate-400 py-6 text-center italic">No API requests recorded yet.</p>
            @else
                <div class="divide-y divide-[#DCE7E9]/70 dark:divide-[#2D3238]">
                    @foreach($apiPulse['recent_logs'] as $log)
                        @php
                            $statusClass = $log['response_status'] >= 500
                                ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                                : ($log['response_status'] >= 400
                                    ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'
                                    : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300');
                        @endphp
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold {{ $statusClass }}">{{ $log['response_status'] }}</span>
                                    <span class="text-xs font-mono font-semibold text-slate-800 dark:text-slate-100 truncate">{{ $log['method'] }} {{ $log['path'] }}</span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    {{ $log['token_name'] ?: 'Public / Unauth' }} &bull; <span class="font-mono">{{ $log['ip_address'] }}</span>
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="text-[11px] font-mono font-bold text-slate-600 dark:text-slate-300">{{ $log['response_time_ms'] }} ms</span>
                                <p class="text-[10px] text-slate-400">{{ \Carbon\Carbon::parse($log['created_at'])->diffForHumans() }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Right: Archive Health & Recent Backups --}}
        <div class="bg-white dark:bg-[#1A1D20] rounded-2xl border border-[#DCE7E9] dark:border-[#2D3238] p-5 shadow-xs flex flex-col">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-base font-black text-[#003D43] dark:text-white">Archive Health &amp; Backups</h3>
                @if($isAdmin)
                <a href="{{ route('admin.backups.index') }}" class="text-xs font-bold text-[#00A1AA] hover:underline">Manage &rarr;</a>
                @endif
            </div>

            <div class="rounded-xl bg-[#E6F6F7]/70 dark:bg-[#00A1AA]/10 border border-[#00A1AA]/25 p-3.5 mb-3 flex items-center justify-between gap-3">
                <div class="text-xs">
                    <p class="font-bold text-[#003D43] dark:text-[#4DD8E0]">Automated Backup Schedule</p>
                    <p class="text-slate-600 dark:text-slate-300 mt-0.5">
                        @if($schedule && $schedule['enabled'])
                            {{ ucfirst($schedule['frequency']) }} at <span class="font-mono font-bold">{{ $schedule['time'] }} UTC</span>
                        @else
                            Not enabled
                        @endif
                    </p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase {{ $schedule && $schedule['enabled'] ? 'bg-emerald-500 text-white' : 'bg-amber-500 text-white' }}">
                    {{ $schedule && $schedule['enabled'] ? 'Active' : 'Off' }}
                </span>
            </div>

            @if(empty($backups))
                <p class="text-sm text-slate-400 py-4 text-center italic">No backups recorded yet.</p>
            @else
                <div class="divide-y divide-[#DCE7E9]/70 dark:divide-[#2D3238]">
                    @foreach($backups as $bk)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-mono font-bold text-slate-800 dark:text-slate-100 truncate">{{ $bk['filename'] }}</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $bk['created_by'] ?: 'System' }} &bull; {{ \Carbon\Carbon::parse($bk['created_at'])->format('d M Y H:i') }} UTC</p>
                            </div>
                            <span class="shrink-0 px-2 py-0.5 rounded bg-slate-100 dark:bg-[#252830] text-[11px] font-mono font-bold text-slate-700 dark:text-slate-200">
                                {{ number_format($bk['size'] / 1048576, 1) }} MB
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
