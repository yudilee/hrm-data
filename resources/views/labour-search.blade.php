@extends('layouts.app')

@section('title', 'Labour Search (RTS) - HRM Master Data Hub')

@section('breadcrumb')
    <x-ui.breadcrumb :items="[['label' => 'Labour Code Search']]" />
@endsection

@section('content')
@php $isAdmin = auth()->check() && auth()->user()->role === 'admin'; @endphp
<div class="space-y-6" x-data="labourSearch()">

    <x-ui.help-panel>
        <x-slot name="trigger"><span label="How to use this tool"></span></x-slot>
        <p class="text-xs leading-relaxed">
            <strong>Labour Code Search</strong> looks up official RTS and custom labour operations for a vehicle model based on the <strong>exact first 6 alphanumeric characters</strong> of the chassis/VIN.
        </p>
        <ul class="list-disc pl-5 mt-1 text-xs space-y-0.5">
            <li>Enter a full VIN (17 characters) or at least the 6-character model prefix (e.g. <code>WDD168</code>).</li>
            <li>Results merge official catalog codes and user-added <span class="font-bold text-[#00757C]">Custom</span> codes (stored separately so official rebuilds never wipe them).</li>
            <li>Use <strong>+ Add Custom Code</strong> to save a missing operation immediately for this 6-character prefix — later Job Cards and searches will find it automatically.</li>
        </ul>
    </x-ui.help-panel>

    <!-- Header/Search Section -->
    <div class="rounded-2xl bg-white dark:bg-[#1A1D20] p-6 sm:p-8 shadow-sm border border-[#DCE7E9] dark:border-[#2D3238]">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-black text-[#003D43] dark:text-white tracking-tight">RTS Labour Search</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Lookup official &amp; custom labour operations and estimated hours by 6-char VIN prefix.</p>
            </div>
            <button type="button" @click="openCustomModal()"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#003D43] hover:bg-[#002B30] text-white px-4 py-2.5 text-sm font-bold shadow-sm transition-colors cursor-pointer shrink-0">
                <svg class="w-4 h-4 text-[#4DD8E0]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                Add Custom Code
            </button>
        </div>

        <form @submit.prevent="performSearch" class="flex flex-col sm:flex-row gap-4">
            <div class="relative flex-grow">
                <div class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400 dark:text-slate-500">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <input type="text" x-model="chassisInput" id="chassis"
                    class="block w-full pl-11 rounded-xl border-0 py-3.5 px-4 text-slate-900 dark:text-white bg-[#F4F8F9] dark:bg-[#001112] ring-1 ring-inset ring-[#DCE7E9] dark:ring-[#2D3238] placeholder:text-slate-400 focus:ring-2 focus:ring-inset focus:ring-[#00A1AA] sm:text-lg font-mono uppercase transition-all"
                    placeholder="ENTER VIN OR 6-CHAR PREFIX (EG. W1N243...)">
            </div>
            <button type="submit" class="inline-flex justify-center items-center rounded-xl bg-[#00A1AA] px-8 py-3.5 text-sm font-bold text-white shadow-lg shadow-[#00A1AA]/25 hover:bg-[#008C94] transition-all active:scale-95 disabled:opacity-50 cursor-pointer" :disabled="isLoading">
                <span x-show="!isLoading">Perform Lookup</span>
                <span x-show="isLoading" class="flex items-center gap-2">
                    <svg class="animate-spin h-4 w-4" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Searching...
                </span>
            </button>
        </form>

        <div x-show="error" class="mt-4 p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-sm font-medium" x-text="error" x-cloak></div>
        <div x-show="notice" class="mt-4 p-4 rounded-xl bg-[#E6F6F7] dark:bg-[#00A1AA]/15 border border-[#00A1AA]/30 text-[#003D43] dark:text-[#4DD8E0] text-sm font-semibold" x-text="notice" x-cloak></div>
    </div>

    <!-- Results Section -->
    <div x-show="hasSearched && !isLoading" class="space-y-6" x-cloak>
        <!-- Results Summary Bar -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 px-2">
            <div>
                <h3 class="text-sm font-bold text-slate-500 uppercase tracking-widest">Search Results</h3>
                <p class="text-slate-900 dark:text-slate-200 font-medium">
                    Found <span class="text-[#00A1AA] font-bold" x-text="results.total_results"></span> operations
                    <template x-if="results.custom_count > 0">
                        <span class="text-xs font-bold text-[#00757C] dark:text-[#4DD8E0]">(<span x-text="results.custom_count"></span> custom)</span>
                    </template>
                    for model prefix
                    <span class="bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] px-2 py-0.5 rounded font-mono font-bold" x-text="results.model_prefix"></span>
                </p>
                <div class="flex flex-wrap items-center gap-3 mt-2" x-show="!new URLSearchParams(window.location.search).get('compact')">
                    <template x-if="results.vehicle_id">
                        <a :href="'/master-vehicles/' + results.vehicle_id" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] hover:bg-[#00A1AA] hover:text-white transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                            View Vehicle Profile
                        </a>
                    </template>
                    <template x-if="chassisInput.length >= 6">
                        <a :href="'/service-history?chasn=' + encodeURIComponent(chassisInput.toUpperCase())" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-slate-100 dark:bg-[#252830] text-[#003D43] dark:text-slate-200 hover:bg-[#003D43] hover:text-white transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            View Service History
                        </a>
                    </template>
                    <button type="button" @click="openCustomModal()" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-[#00A1AA]/10 text-[#00757C] dark:text-[#4DD8E0] border border-[#00A1AA]/30 hover:bg-[#00A1AA] hover:text-white transition-colors cursor-pointer">
                        + Add missing code for <span class="font-mono" x-text="results.model_prefix"></span>
                    </button>
                </div>
            </div>
            <div class="relative max-w-xs w-full">
                <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path>
                    </svg>
                </div>
                <input type="text" x-model="searchFilter" class="block w-full pl-9 rounded-lg border-0 py-2 text-sm text-slate-900 dark:text-white bg-white dark:bg-[#1A1D20] ring-1 ring-inset ring-[#DCE7E9] dark:ring-[#2D3238] placeholder:text-slate-400 focus:ring-2 focus:ring-[#00A1AA]" placeholder="Filter results...">
            </div>
        </div>

        <div class="flex flex-col lg:flex-row gap-6 items-start">
            <!-- Left Col: Groups -->
            <div class="w-full lg:w-96 shrink-0 space-y-2 lg:max-h-[750px] overflow-y-auto pr-2">
                <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest px-2 mb-2 block font-mono">Operation Groups</label>
                <div class="space-y-1.5">
                    <template x-for="(items, name) in groupedData" :key="name">
                        <button @click="activeGroup = name"
                            class="w-full text-left px-4 py-4 rounded-xl transition-all flex items-center justify-between group border border-transparent cursor-pointer"
                            :class="activeGroup === name ? 'bg-[#003D43] text-white shadow-lg shadow-[#003D43]/20 border-l-4 border-l-[#00A1AA]' : 'bg-white dark:bg-[#1A1D20] hover:bg-[#E6F6F7]/50 dark:hover:bg-white/5 text-slate-700 dark:text-slate-300 ring-1 ring-[#DCE7E9] dark:ring-[#2D3238]'">
                            <span class="text-[11px] font-bold truncate pr-3 uppercase tracking-tight" x-text="name"></span>
                            <span class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full"
                                :class="activeGroup === name ? 'bg-[#00A1AA] text-white' : 'bg-[#F4F8F9] dark:bg-[#001112] text-slate-500 dark:text-slate-400'"
                                x-text="items.length"></span>
                        </button>
                    </template>
                    <div x-show="Object.keys(groupedData).length === 0" class="rounded-xl border border-dashed border-[#DCE7E9] dark:border-[#2D3238] p-6 text-center text-xs text-slate-500">
                        No matching labour operations found.
                        <button type="button" @click="openCustomModal()" class="mt-2 block mx-auto font-bold text-[#00A1AA] hover:underline cursor-pointer">+ Add Custom Code</button>
                    </div>
                </div>
            </div>

            <!-- Right Col: Table -->
            <div class="flex-grow w-full bg-white dark:bg-[#1A1D20] rounded-2xl shadow-sm border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden flex flex-col lg:h-[750px]">
                <div class="bg-[#F4F8F9] dark:bg-[#0C1819] px-6 py-4 border-b border-[#DCE7E9] dark:border-[#2D3238] shrink-0">
                    <h3 class="text-sm font-bold text-[#003D43] dark:text-white truncate">
                        Details: <span class="text-[#00A1AA]" x-text="activeGroup || '—'"></span>
                    </h3>
                </div>
                <div class="flex-grow overflow-x-auto overflow-y-auto">
                    <table class="min-w-full divide-y divide-[#DCE7E9] dark:divide-[#2D3238]">
                        <thead class="bg-[#F4F8F9]/80 dark:bg-[#0C1819]/90 sticky top-0 z-10 backdrop-blur-md">
                            <tr>
                                <th class="w-28 px-6 py-3 text-left text-[10px] font-bold text-slate-400 uppercase tracking-widest">Key / Code</th>
                                <th class="px-6 py-3 text-left text-[10px] font-bold text-slate-400 uppercase tracking-widest">Description</th>
                                <th class="w-28 px-6 py-3 text-right text-[10px] font-bold text-slate-400 uppercase tracking-widest">Hours</th>
                                @if($isAdmin)
                                <th class="w-16 px-4 py-3 text-right text-[10px] font-bold text-slate-400 uppercase tracking-widest"></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#DCE7E9]/60 dark:divide-[#2D3238] bg-white dark:bg-[#1A1D20]">
                            <template x-if="activeGroup && groupedData[activeGroup]">
                                <template x-for="item in groupedData[activeGroup]" :key="(item.is_custom ? 'c-' : 'o-') + item.id">
                                    <tr class="hover:bg-[#E6F6F7]/40 dark:hover:bg-[#00A1AA]/10 transition-colors">
                                        <td class="px-6 py-4 text-xs font-mono font-bold text-[#003D43] dark:text-[#4DD8E0] whitespace-nowrap">
                                            <div x-text="item.labour_key || item.code"></div>
                                            <template x-if="item.is_custom">
                                                <span class="mt-1 inline-flex items-center px-1.5 py-0.5 rounded bg-[#E6F6F7] dark:bg-[#00A1AA]/25 text-[#00757C] dark:text-[#4DD8E0] border border-[#00A1AA]/30 text-[9px] font-extrabold uppercase tracking-wider">Custom</span>
                                            </template>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-slate-700 dark:text-slate-200 leading-relaxed font-semibold">
                                            <div x-text="item.description"></div>
                                            <template x-if="item.is_custom">
                                                <div class="mt-1 text-[11px] font-normal text-slate-500 dark:text-slate-400">
                                                    Added via <span class="uppercase font-semibold" x-text="item.source"></span>
                                                    <span x-show="item.created_by_name" x-text="'by ' + item.created_by_name"></span>
                                                    <span x-show="item.odoo_job_card_ref" x-text="'• JC: ' + item.odoo_job_card_ref"></span>
                                                </div>
                                            </template>
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <span class="inline-flex items-center rounded-lg bg-emerald-50 dark:bg-emerald-900/30 px-3 py-1 text-sm font-bold text-emerald-700 dark:text-emerald-400 ring-1 ring-inset ring-emerald-600/20 dark:ring-emerald-500/30 whitespace-nowrap font-mono" x-text="Number(item.time_hours).toFixed(2)"></span>
                                        </td>
                                        @if($isAdmin)
                                        <td class="px-4 py-4 text-right">
                                            <button x-show="item.is_custom" type="button" @click="deleteCustom(item)" title="Remove custom code"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </td>
                                        @endif
                                    </tr>
                                </template>
                            </template>
                        </tbody>
                    </table>
                    <div x-show="!activeGroup" class="p-20 text-center">
                        <p class="text-slate-400 italic font-medium">Select a group from the list to view operations, or add a custom code.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty State -->
    <div x-show="!hasSearched && !isLoading" class="py-16 flex flex-col items-center justify-center text-center">
        <div class="w-20 h-20 bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] rounded-3xl flex items-center justify-center text-[#00A1AA]/60 mb-6 shadow-xs">
            <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
            </svg>
        </div>
        <h2 class="text-xl font-bold text-[#003D43] dark:text-white">Start your lookup</h2>
        <p class="mt-2 text-slate-500 dark:text-slate-400 max-w-sm">Enter a full Chassis Number (VIN) or 6-character model prefix to retrieve official RTS and custom labour operations.</p>
    </div>

    <!-- Add Custom Labour Code Modal -->
    <div x-show="showCustomModal" x-cloak class="fixed inset-0 z-[80] flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-[#001112]/60 backdrop-blur-sm" @click="showCustomModal = false"></div>
        <div class="relative w-full max-w-lg rounded-2xl bg-white dark:bg-[#1A1D20] border border-[#DCE7E9] dark:border-[#2D3238] shadow-2xl overflow-hidden">
            <div class="bg-gradient-to-r from-[#003D43] to-[#00A1AA] px-6 py-4 flex items-center justify-between text-white">
                <div>
                    <h3 class="text-base font-black">Add Custom Labour Code</h3>
                    <p class="text-[11px] text-[#B8F0F3]">Saved separately &bull; Immediately searchable for this 6-char prefix</p>
                </div>
                <button type="button" @click="showCustomModal = false" class="p-1.5 rounded-lg hover:bg-white/15 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form @submit.prevent="submitCustom()" class="p-6 space-y-4">
                <div x-show="customError" class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-semibold" x-text="customError"></div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Chassis / 6-Char Prefix *</label>
                        <input type="text" x-model="customForm.chassis" required maxlength="50" placeholder="WDD168..."
                            class="w-full rounded-xl px-3.5 py-2.5 text-sm font-mono uppercase bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none">
                        <p class="mt-1 text-[10px] text-slate-500">Prefix extracted: <strong class="font-mono text-[#00757C] dark:text-[#4DD8E0]" x-text="extractedPrefix || '—'"></strong></p>
                    </div>
                    <div>
                        <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Labour Code *</label>
                        <input type="text" x-model="customForm.code" required maxlength="100" placeholder="CUST-001"
                            class="w-full rounded-xl px-3.5 py-2.5 text-sm font-mono uppercase bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Description *</label>
                    <textarea x-model="customForm.description" required rows="3" maxlength="1000" placeholder="Describe the labour operation..."
                        class="w-full rounded-xl px-3.5 py-2.5 text-sm bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Standard Hours *</label>
                        <input type="number" x-model="customForm.time_hours" required min="0" max="999.99" step="0.05" placeholder="1.50"
                            class="w-full rounded-xl px-3.5 py-2.5 text-sm font-mono bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Group Name</label>
                        <input type="text" x-model="customForm.group_name" maxlength="255" placeholder="99 - Custom"
                            class="w-full rounded-xl px-3.5 py-2.5 text-sm bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#4DD8E0] mb-1">Odoo Job Card Ref (Optional)</label>
                    <input type="text" x-model="customForm.odoo_job_card_ref" maxlength="100" placeholder="JC/2026/00123"
                        class="w-full rounded-xl px-3.5 py-2.5 text-sm font-mono bg-[#F4F8F9] dark:bg-[#001112] border border-[#DCE7E9] dark:border-[#2D3238] text-slate-900 dark:text-white focus:border-[#00A1AA] focus:ring-2 focus:ring-[#00A1AA]/20 outline-none">
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showCustomModal = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-[#252830] cursor-pointer">Cancel</button>
                    <button type="submit" :disabled="savingCustom" class="px-5 py-2.5 rounded-xl bg-[#00A1AA] hover:bg-[#008C94] disabled:opacity-60 text-white text-sm font-bold shadow-sm transition-colors cursor-pointer">
                        <span x-show="!savingCustom">Save Custom Code</span>
                        <span x-show="savingCustom">Saving...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('labourSearch', () => ({
            chassisInput: new URLSearchParams(window.location.search).get('chassis') || '',
            isLoading: false,
            hasSearched: false,
            error: null,
            notice: null,
            searchFilter: '',
            activeGroup: null,
            results: { model_prefix: '', total_results: 0, custom_count: 0, vehicle_id: null, data: [] },
            showCustomModal: false,
            savingCustom: false,
            customError: null,
            customForm: { chassis: '', code: '', description: '', time_hours: '0.50', group_name: '99 - Custom', odoo_job_card_ref: '' },

            init() {
                if (this.chassisInput) {
                    this.performSearch();
                }
            },

            get extractedPrefix() {
                const clean = (this.customForm.chassis || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
                return clean.length >= 6 ? clean.substring(0, 6) : '';
            },

            openCustomModal() {
                this.customError = null;
                this.customForm.chassis = (this.results.model_prefix || this.chassisInput || '').toUpperCase();
                this.customForm.group_name = this.customForm.group_name || '99 - Custom';
                this.showCustomModal = true;
            },

            async submitCustom() {
                this.customError = null;
                if (!this.extractedPrefix) {
                    this.customError = 'Please provide at least 6 alphanumeric chassis characters.';
                    return;
                }
                this.savingCustom = true;
                try {
                    const response = await fetch('/web-api/labour-codes/custom', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify(this.customForm),
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        throw new Error(data.error || data.message || 'Failed to save custom code.');
                    }
                    const savedPrefix = data.data?.model_prefix || this.extractedPrefix;
                    const savedGroup = data.data?.group_name || '99 - Custom';
                    this.showCustomModal = false;
                    this.notice = data.message || 'Custom labour code saved.';
                    this.customForm = { chassis: savedPrefix, code: '', description: '', time_hours: '0.50', group_name: '99 - Custom', odoo_job_card_ref: '' };
                    this.chassisInput = this.chassisInput.length >= 6 ? this.chassisInput : savedPrefix;
                    await this.performSearch();
                    if (this.groupedData[savedGroup]) {
                        this.activeGroup = savedGroup;
                    }
                } catch (e) {
                    this.customError = e.message;
                } finally {
                    this.savingCustom = false;
                }
            },

            async deleteCustom(item) {
                if (!confirm(`Remove custom code ${item.code} (${item.model_prefix})?`)) return;
                try {
                    const response = await fetch(`/web-api/labour-codes/custom/${item.id}`, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.error || data.message || 'Delete failed.');
                    this.notice = data.message || 'Custom labour code removed.';
                    await this.performSearch();
                } catch (e) {
                    this.error = e.message;
                }
            },

            get filteredData() {
                let term = this.searchFilter.toLowerCase();
                if (!term) return this.results.data;
                return this.results.data.filter(item => {
                    return (item.description && item.description.toLowerCase().includes(term)) ||
                           (item.group_name && item.group_name.toLowerCase().includes(term)) ||
                           (item.labour_key && item.labour_key.toLowerCase().includes(term)) ||
                           (item.code && item.code.toLowerCase().includes(term));
                });
            },

            get groupedData() {
                let grouped = {};
                this.filteredData.forEach(item => {
                    let name = item.group_name || 'Uncategorized';
                    if (!grouped[name]) {
                        grouped[name] = [];
                    }
                    grouped[name].push(item);
                });
                return grouped;
            },

            async performSearch() {
                if (this.chassisInput.replace(/[^a-zA-Z0-9]/g, '').length < 6) {
                    this.error = 'Please enter a valid chassis number (at least 6 alphanumeric characters).';
                    return;
                }
                this.isLoading = true;
                this.error = null;
                try {
                    let response = await fetch(`/web-api/labour-codes?chassis_number=${encodeURIComponent(this.chassisInput)}`);
                    let data = await response.json();
                    if (!response.ok) throw new Error(data.error || 'Failed to fetch data.');
                    this.results = data;
                    this.hasSearched = true;

                    let sortedGroups = Object.keys(this.groupedData).sort();
                    if (sortedGroups.length > 0 && (!this.activeGroup || !this.groupedData[this.activeGroup])) {
                        this.activeGroup = sortedGroups[0];
                    }
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.isLoading = false;
                }
            }
        }));
    });
</script>
@endpush
@endsection
