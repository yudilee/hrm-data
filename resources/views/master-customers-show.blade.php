@extends('layouts.app')

@section('title', ($customer->name ?: 'Customer Detail') . ' - HRM Master Data Hub')

@section('breadcrumb')
<x-ui.breadcrumb :items="[
    ['label' => 'Master Customers', 'url' => route('master-customers.index')],
    ['label' => 'Customer Detail']
]" />
@endsection

@section('content')
<div class="space-y-8">
    <!-- Hero Header -->
    <div class="rounded-3xl bg-white dark:bg-slate-800 p-8 shadow-sm ring-1 ring-gray-200 dark:ring-slate-700 lg:p-12 relative overflow-hidden">
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-8">
            <div class="space-y-4">
                <div class="flex items-center gap-4">
                    <a href="{{ route('master-customers.index') }}" class="inline-flex items-center text-xs font-semibold text-slate-500 hover:text-[#003D43] dark:hover:text-[#4DD8E0] transition-colors mr-2">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                        Back
                    </a>
                    <span class="inline-flex items-center rounded-xl bg-[#E6F6F7] dark:bg-[#00A1AA]/20 px-3 py-1 text-xs font-bold text-[#003D43] dark:text-[#4DD8E0] ring-1 ring-inset ring-[#00A1AA]/30 uppercase tracking-widest">
                        Customer Profile
                    </span>
                    <span class="h-4 w-px bg-gray-200 dark:bg-slate-700"></span>
                    <span class="text-xs font-mono text-gray-400 dark:text-slate-500">ID: {{ $customer->id }}</span>
                    @if($customer->source === 'vehicle_import')
                        <span class="inline-flex items-center rounded-lg bg-amber-50 dark:bg-amber-900/30 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-400 ring-1 ring-inset ring-amber-600/20 dark:ring-amber-500/30 uppercase">Legacy record</span>
                    @endif
                </div>
                <div>
                    <h1 class="text-4xl font-extrabold text-gray-900 dark:text-white tracking-tight">{{ $customer->title ?: '' }} {{ $customer->name ?: ($customer->company_name ?: '(No Name)') }}</h1>
                    <p class="mt-2 text-xl text-gray-500 dark:text-slate-400 font-medium">{{ $customer->company_name ?: 'Private Individual' }}</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#E6F6F7] dark:bg-[#00A1AA]/15 px-3.5 py-2 text-xs font-bold text-[#003D43] dark:text-[#4DD8E0] border border-[#00A1AA]/25">
                    <span class="w-2 h-2 rounded-full bg-[#00A1AA]"></span>
                    Pre-Odoo Archive Record (Read-Only)
                </span>
                @php
                    $firstVehicleWithVin = $customer->vehicles->first(fn($v) => !empty($v->chassis_no));
                @endphp
                @if($firstVehicleWithVin)
                <a href="{{ route('service-history.index', ['chasn' => $firstVehicleWithVin->chassis_no]) }}"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#00A1AA] px-5 py-2.5 text-sm font-bold text-white shadow-lg shadow-[#00A1AA]/25 hover:bg-[#008C94] transition-all active:scale-95">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    View Service History
                </a>
                @endif
            </div>
        </div>
        <!-- Abstract Background Shape -->
        <div class="absolute -right-20 -top-20 w-80 h-80 bg-emerald-50 dark:bg-emerald-900/20 rounded-full blur-3xl opacity-50"></div>
    </div>

    <!-- Info Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <!-- Customer Details -->
        <div class="lg:col-span-2 space-y-8">
            <div class="rounded-2xl bg-white dark:bg-slate-800 p-8 shadow-sm ring-1 ring-gray-200 dark:ring-slate-700">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-8 flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-gray-100 dark:bg-slate-900 flex items-center justify-center text-gray-500 dark:text-slate-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                    </div>
                    Contact & Address
                </h3>
                
                <div class="space-y-8">
                    @if($customer->full_address)
                    <div class="space-y-1">
                        <label class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">Full Billing Address</label>
                        <p class="text-lg text-gray-900 dark:text-white leading-relaxed font-medium">{{ $customer->full_address }}</p>
                    </div>
                    @endif

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-y-8 gap-x-12">
                        <div class="space-y-1">
                            <label class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">Email Address</label>
                            <p class="text-lg font-bold text-[#00A1AA] dark:text-[#4DD8E0]">{{ $customer->email ?: '-' }}</p>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">System ID</label>
                            <p class="text-lg font-mono font-bold text-gray-900 dark:text-white">#{{ $customer->id }}</p>
                        </div>
                    </div>

                    <div class="pt-8 border-t border-gray-100 dark:border-slate-700">
                        <label class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest block mb-4">Phone Numbers</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            @foreach(['telp_1', 'telp_2', 'telp_3', 'telp_4'] as $tel)
                                @if($customer->$tel)
                                    <div class="p-4 rounded-xl bg-gray-50 dark:bg-slate-900 border border-gray-100 dark:border-slate-700 flex items-center gap-3 transition-colors">
                                        <svg class="w-4 h-4 text-emerald-500 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1.01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 7.5V5z"></path>
                                        </svg>
                                        <span class="text-sm font-mono font-bold text-gray-700 dark:text-slate-200">{{ $customer->$tel }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

                <div class="rounded-2xl bg-white dark:bg-[#1A1D20] p-6 sm:p-8 shadow-xs border border-[#DCE7E9] dark:border-[#2D3238]">
                <h3 class="text-lg font-bold text-[#003D43] dark:text-white mb-5">Owned Vehicles ({{ $customer->vehicles->count() }})</h3>
                @if($customer->vehicles->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($customer->vehicles as $vehicle)
                    <div class="p-5 rounded-2xl bg-[#F4F8F9]/60 dark:bg-[#001112]/50 border border-[#DCE7E9] dark:border-[#2D3238] hover:border-[#00A1AA] transition-all flex flex-col justify-between gap-3">
                        <div>
                            <a href="{{ route('master-vehicles.show', $vehicle->id) }}" class="text-lg font-bold text-[#003D43] dark:text-white hover:text-[#00A1AA] transition-colors">
                                {{ $vehicle->registration_no ?: '(No Plate)' }}
                            </a>
                            <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">{{ $vehicle->description ?: 'Unknown Model' }}</p>
                            <div class="flex flex-wrap items-center gap-2 mt-2">
                                <span class="text-[10px] font-mono font-bold text-slate-500 dark:text-slate-400 bg-white dark:bg-[#1A1D20] px-1.5 py-0.5 rounded border border-[#DCE7E9] dark:border-[#2D3238]">{{ $vehicle->chassis_no ?: 'No VIN' }}</span>
                                @if($vehicle->last_service_date)
                                <span class="text-[10px] font-bold text-[#003D43] dark:text-[#4DD8E0] bg-[#E6F6F7] dark:bg-[#00A1AA]/20 px-1.5 py-0.5 rounded">
                                    {{ $vehicle->last_service_date->format('M Y') }}
                                </span>
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 pt-2 border-t border-[#DCE7E9]/70 dark:border-[#2D3238]">
                            <a href="{{ route('master-vehicles.show', $vehicle->id) }}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-700 dark:text-slate-200 hover:bg-[#003D43] hover:text-white transition-colors">Profile</a>
                            @if($vehicle->chassis_no)
                            <a href="{{ route('service-history.index', ['chasn' => $vehicle->chassis_no]) }}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] hover:bg-[#00A1AA] hover:text-white transition-colors">History</a>
                            <a href="{{ route('labour-search', ['chassis' => $vehicle->chassis_no]) }}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-600 hover:text-white transition-colors">Labour</a>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-center py-10 rounded-2xl border-2 border-dashed border-[#DCE7E9] dark:border-[#2D3238]">
                    <p class="text-slate-400 dark:text-slate-500 italic">No vehicles registered to this customer.</p>
                </div>
                @endif
            </div>

            <!-- Maintenance History Section -->
            <div class="rounded-2xl bg-white dark:bg-slate-800 p-8 shadow-sm ring-1 ring-gray-200 dark:ring-slate-700">
                <div class="flex items-center justify-between mb-8">
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 flex items-center justify-center text-emerald-600 dark:text-emerald-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        Maintenance History
                    </h3>
                    <span class="bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 text-xs font-bold px-3 py-1 rounded-full">{{ $customer->vehicleServiceHistories->count() }} Total Services</span>
                </div>

                <div class="mb-4 rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800/50 px-4 py-2.5 text-xs text-amber-800 dark:text-amber-200">
                    Walk-in placeholder DMS visits (e.g. <span class="font-mono font-semibold">C9999999</span>, <span class="font-mono font-semibold">W9999998</span>) are excluded from customer-level rollups. Lookup individual visits by chassis in <a href="{{ route('service-history.index') }}" class="font-bold underline hover:text-[#00A1AA]">Service History</a>.
                </div>

                <div class="space-y-4">
                    @forelse($customer->vehicleServiceHistories as $history)
                    <div class="flex items-start gap-6 p-6 rounded-2xl bg-gray-50 dark:bg-slate-900 border border-gray-100 dark:border-slate-700 hover:bg-white dark:hover:bg-slate-800 transition-all group">
                        <div class="flex flex-col items-center">
                            <span class="text-xs font-bold text-gray-400 dark:text-slate-500 uppercase">{{ $history->DINVN ? $history->DINVN->format('M') : '???' }}</span>
                            <span class="text-2xl font-black text-gray-900 dark:text-white">{{ $history->DINVN ? $history->DINVN->format('d') : '??' }}</span>
                            <span class="text-xs font-bold text-gray-400 dark:text-slate-500">{{ $history->DINVN ? $history->DINVN->format('Y') : '????' }}</span>
                        </div>
                        <div class="flex-1 space-y-2">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    @if($history->vehicle_id)
                                    <a href="{{ route('master-vehicles.show', $history->vehicle_id) }}?search={{ urlencode($history->CINVN) }}" class="text-sm font-bold text-[#00757C] dark:text-[#4DD8E0] hover:underline flex items-center gap-1 group" title="View on Vehicle Profile">
                                        {{ $history->CINVN ?: 'No Invoice' }}
                                        <svg class="w-3 h-3 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                                    </a>
                                    @else
                                    <span class="text-sm font-bold text-gray-900 dark:text-white">{{ $history->CINVN ?: 'No Invoice' }}</span>
                                    @endif
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ str_starts_with($history->source, 'HRM') ? 'bg-[#E6F6F7] text-[#003D43] dark:bg-[#00A1AA]/30 dark:text-[#4DD8E0]' : 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400' }}">
                                        {{ $history->source }}
                                    </span>
                                </div>
                                <div class="text-right">
                                    <p class="text-xs font-bold text-gray-900 dark:text-white">KM: {{ number_format($history->EKMPOS) }}</p>
                                </div>
                            </div>
                            
                            <div class="flex items-center gap-2">
                                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1"></path>
                                </svg>
                                <span class="text-xs font-bold text-[#00757C] dark:text-[#4DD8E0]">{{ $history->CNPOL }} ({{ $history->CHASN }})</span>
                            </div>

                            @if(count($history->labours) > 0)
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach(collect($history->labours)->take(3) as $labour)
                                    <span class="inline-flex items-center rounded-lg bg-gray-100 dark:bg-slate-800 px-2 py-1 text-[10px] font-medium text-gray-600 dark:text-slate-400 border border-gray-200 dark:border-slate-700">
                                        {{ $labour->description ?: $labour->code }}
                                    </span>
                                @endforeach
                                @if(count($history->labours) > 3)
                                    <span class="text-[10px] text-gray-400 font-bold px-1">+{{ count($history->labours) - 3 }} more</span>
                                @endif
                            </div>
                            @endif
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-12 rounded-2xl border-2 border-dashed border-gray-100 dark:border-slate-700">
                        <p class="text-gray-400 dark:text-slate-500 italic">No maintenance history found for this customer's vehicles.</p>
                    </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Sidebar Info: Stats & Activity -->
        <div class="space-y-8">
            <!-- Account Summary Card -->
            <div class="rounded-2xl bg-gradient-to-br from-[#003D43] to-[#005B63] p-8 text-white shadow-xl dark:shadow-none relative overflow-hidden">
                <div class="relative z-10">
                    <h3 class="text-lg font-bold mb-6 text-[#B8F0F3]">Account Summary</h3>
                    <div class="space-y-6">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-white/75 font-medium">Customer Since</span>
                            <span class="text-sm font-bold text-white">{{ $customer->date_created ? $customer->date_created->format('d M Y') : 'Unknown' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-white/75 font-medium">Data Source</span>
                            <span class="text-sm font-bold text-white uppercase">{{ $customer->source ?: 'MASTER' }}</span>
                        </div>
                        <div class="pt-6 border-t border-white/15">
                            <div class="flex items-center text-[#4DD8E0] gap-2 font-bold text-sm">
                                <span class="relative flex h-2.5 w-2.5">
                                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-[#00A1AA]"></span>
                                </span>
                                Pre-Odoo Archive Active
                            </div>
                        </div>
                    </div>
                </div>
                <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-[#00A1AA]/25 rounded-full blur-3xl opacity-70"></div>
            </div>

            <!-- Activity Log -->
            <div class="rounded-2xl bg-white dark:bg-[#1A1D20] p-8 shadow-xs border border-[#DCE7E9] dark:border-[#2D3238]">
                <h3 class="text-lg font-bold text-[#003D43] dark:text-white mb-6 flex items-center gap-2">
                    <svg class="w-5 h-5 text-[#00A1AA]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    Recent Activity
                </h3>
                <div class="space-y-6">
                    <div class="flex gap-4">
                        <div class="flex flex-col items-center">
                            <div class="w-3 h-3 rounded-full bg-[#00A1AA] shadow-[0_0_8px_rgba(0,161,170,0.45)]"></div>
                            <div class="w-0.5 h-full bg-[#DCE7E9] dark:bg-[#2D3238]"></div>
                        </div>
                        <div class="pb-4">
                            <p class="text-xs font-bold text-slate-900 dark:text-white">Record Initialized</p>
                            <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-1 uppercase tracking-wider">Pre-Odoo DMS Archive</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        let rv = [];
        try { rv = JSON.parse(localStorage.getItem('recently_viewed')) || []; } catch(e) {}
        rv = rv.filter(i => i.url !== window.location.pathname);
        rv.unshift({
            name: '{{ addslashes($customer->name ?: ($customer->company_name ?: "Customer " . $customer->id)) }}',
            url: window.location.pathname,
            type: 'customer'
        });
        if(rv.length > 5) rv.pop();
        localStorage.setItem('recently_viewed', JSON.stringify(rv));
    });
</script>
@endpush
@endsection
