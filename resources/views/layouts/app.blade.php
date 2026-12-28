@php
    $pendingTokenRequests = 0;
    if (auth()->check() && auth()->user()->role === 'admin') {
        try {
            $pendingTokenRequests = (int) \Illuminate\Support\Facades\Cache::remember(
                'nav_pending_token_requests',
                60,
                fn () => \Illuminate\Support\Facades\DB::table('token_requests')->where('status', 'pending')->count()
            );
        } catch (\Throwable $e) {
            $pendingTokenRequests = 0;
        }
    }

    $isOverviewActive = request()->routeIs('dashboard') || request()->routeIs('service-history*') || request()->routeIs('stock-movement*') || request()->routeIs('labour-search*') || request()->routeIs('supersessions*');
    $isMasterActive = request()->routeIs('master-vehicles*') || request()->routeIs('master-customers*') || request()->routeIs('master-suppliers*');
    $isOdooActive = request()->routeIs('user.api-tokens*') || request()->routeIs('admin.api-tokens*') || request()->routeIs('admin.token-requests*') || request()->routeIs('admin.api-logs*');
    $isSystemActive = request()->routeIs('admin.backups*') || request()->routeIs('import*') || request()->routeIs('admin.users*') || request()->routeIs('admin.sessions*') || request()->routeIs('admin.audit-logs*') || request()->routeIs('admin.login-attempts*') || request()->routeIs('admin.log-viewer*') || request()->routeIs('settings*');

    $navLinkBase = 'flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors';
    $navLinkActive = 'bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#003D43] dark:text-[#4DD8E0] font-bold border-l-[3px] border-[#00A1AA]';
    $navLinkIdle = 'text-slate-600 dark:text-slate-400 hover:bg-[#E6F6F7]/60 dark:hover:bg-white/5 hover:text-[#003D43] dark:hover:text-white border-l-[3px] border-transparent';
@endphp
<!DOCTYPE html>
<html lang="en" id="html-root">
<head>
    <script>
        // Default theme: light (matching MRFS & Control Tower)
        const theme = localStorage.getItem('theme') || 'light';
        if (theme === 'dark') {
            document.documentElement.classList.add('dark');
            document.documentElement.style.colorScheme = 'dark';
        } else {
            document.documentElement.classList.remove('dark');
            document.documentElement.style.colorScheme = 'light';
        }
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#003D43">
    <title>@yield('title', config('app.name', 'HRM Master Data Hub')) — {{ config('app.name', 'HRM Master Data Hub') }}</title>
    <link rel="icon" href="{{ asset('images/logo-dark.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;700&family=Lato:wght@400;600;700;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-[#F4F8F9] dark:bg-[#001112] text-slate-800 dark:text-slate-100 min-h-screen flex font-sans antialiased"
    x-data="{
        sidebarOpen: window.innerWidth >= 1280,
        mobileSidebarOpen: false,
        darkMode: document.documentElement.classList.contains('dark'),
        isPageLoading: false,
        openGroups: (() => {
            const defaults = {
                overview: true,
                master: true,
                odoo: {{ $isOdooActive ? 'true' : 'true' }},
                system: {{ $isSystemActive ? 'true' : 'false' }},
            };
            try {
                const saved = JSON.parse(localStorage.getItem('hrm_nav_groups') || '{}');
                return {
                    overview: saved.overview ?? defaults.overview,
                    master: saved.master ?? defaults.master,
                    odoo: {{ $isOdooActive ? 'true' : '(saved.odoo ?? defaults.odoo)' }},
                    system: {{ $isSystemActive ? 'true' : '(saved.system ?? defaults.system)' }},
                };
            } catch (e) {
                return defaults;
            }
        })(),
        toggleGroup(name) {
            this.openGroups[name] = !this.openGroups[name];
            try { localStorage.setItem('hrm_nav_groups', JSON.stringify(this.openGroups)); } catch (e) {}
        }
    }"
    x-init="
        $watch('darkMode', val => {
            document.documentElement.classList.toggle('dark', val);
            document.documentElement.style.colorScheme = val ? 'dark' : 'light';
            localStorage.setItem('theme', val ? 'dark' : 'light');
        });
        window.addEventListener('resize', () => {
            if (window.innerWidth >= 1280) mobileSidebarOpen = false;
        });
        window.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') mobileSidebarOpen = false;
        });
        window.addEventListener('beforeunload', () => {
            isPageLoading = true;
        });
    "
    @click="
        let a = $event.target.closest('a');
        if (a && !a.getAttribute('target') && a.getAttribute('href') && !a.getAttribute('href').startsWith('#') && !a.getAttribute('href').startsWith('javascript:') && !a.getAttribute('data-no-loading')) {
            isPageLoading = true;
        }
    "
    @submit="if (!$event.target.hasAttribute('data-no-loading')) isPageLoading = true"
    @keydown.ctrl.k.prevent="$refs.globalSearch?.focus()"
>
    {{-- Top Loading Progress Bar --}}
    <div x-show="isPageLoading" class="loading-progress-bar" x-cloak></div>

    {{-- Sidebar (MRFS style: light in light mode, dark in dark mode, Control Tower teal accents) --}}
    @if(!request('compact'))
    <div x-show="mobileSidebarOpen" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-[#001112]/55 backdrop-blur-sm z-[55] xl:hidden"
        @click="mobileSidebarOpen = false"
    ></div>

    <aside
        :class="{
            'w-64': sidebarOpen,
            'w-16': !sidebarOpen,
            'translate-x-0': mobileSidebarOpen,
            '-translate-x-full xl:translate-x-0': !mobileSidebarOpen
        }"
        class="bg-white dark:bg-[#0C1819] border-r border-[#DCE7E9] dark:border-[#1D3235] text-slate-800 dark:text-slate-200 flex flex-col transition-all duration-300 fixed h-full z-[60] shadow-sm"
    >
        {{-- Brand Lockup (MRFS pattern) --}}
        <div class="flex items-center justify-between px-3.5 border-b border-[#DCE7E9] dark:border-[#1D3235] h-16 shrink-0">
            <a href="{{ route('dashboard') }}" x-show="sidebarOpen" x-cloak class="flex flex-col min-w-0">
                <img x-show="!darkMode" src="{{ asset('images/logo-light.png') }}" alt="Hartono Group" class="h-6 w-auto max-w-[148px] object-contain object-left">
                <img x-show="darkMode" src="{{ asset('images/logo-dark.png') }}" alt="Hartono Group" class="h-6 w-auto max-w-[148px] object-contain object-left">
                <div class="text-[9.5px] font-extrabold uppercase tracking-wider text-[#00A1AA] mt-0.5 truncate">Master Data Hub &bull; Archive</div>
            </a>
            <button @click="sidebarOpen = !sidebarOpen" class="p-1.5 rounded-lg hover:bg-[#E6F6F7] dark:hover:bg-white/10 text-slate-500 dark:text-slate-400 transition-colors shrink-0" aria-label="Toggle sidebar" title="Toggle sidebar">
                <svg x-show="sidebarOpen" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                <svg x-show="!sidebarOpen" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"/></svg>
            </button>
        </div>

        {{-- 4-Group Collapsible Navigation --}}
        <nav class="hrm-sidebar-nav flex-1 p-2.5 space-y-2 overflow-y-auto" aria-label="Sidebar Navigation">
            @if(auth()->check())
            {{-- Group 1: Overview & Lookup --}}
            <div>
                <button type="button" x-show="sidebarOpen" x-cloak @click="toggleGroup('overview')"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 hover:text-[#003D43] dark:hover:text-[#4DD8E0] transition-colors">
                    <span>1. Overview &amp; Lookup</span>
                    <svg class="w-3.5 h-3.5 transition-transform" :class="openGroups.overview ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="!sidebarOpen || openGroups.overview" class="space-y-0.5 mt-0.5">
                    @if(\App\Models\Setting::get('show_dashboard', '1') === '1')
                    <a href="{{ route('dashboard') }}" data-tooltip="Dashboard" @if(request()->routeIs('dashboard')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('dashboard') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Dashboard</span>
                    </a>
                    @endif
                    <a href="{{ route('service-history.index') }}" data-tooltip="Service History" @if(request()->routeIs('service-history*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('service-history*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Service History</span>
                    </a>
                    <a href="{{ route('stock-movement.index') }}" data-tooltip="Stock Movement" @if(request()->routeIs('stock-movement*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('stock-movement*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Stock Movement</span>
                    </a>
                    <a href="{{ route('labour-search') }}" data-tooltip="RTS Labour Lookup" @if(request()->routeIs('labour-search*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('labour-search*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>RTS Labour Lookup</span>
                    </a>
                    <a href="{{ route('supersessions.index') }}" data-tooltip="Part Supersessions" @if(request()->routeIs('supersessions*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('supersessions*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Part Supersessions</span>
                    </a>
                </div>
            </div>

            {{-- Group 2: Master Archive --}}
            <div class="pt-1 border-t border-[#DCE7E9]/70 dark:border-[#1D3235]/70">
                <button type="button" x-show="sidebarOpen" x-cloak @click="toggleGroup('master')"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 hover:text-[#003D43] dark:hover:text-[#4DD8E0] transition-colors">
                    <span>2. Master Archive</span>
                    <svg class="w-3.5 h-3.5 transition-transform" :class="openGroups.master ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="!sidebarOpen || openGroups.master" class="space-y-0.5 mt-0.5">
                    <a href="{{ route('master-vehicles.index') }}" data-tooltip="Vehicles" @if(request()->routeIs('master-vehicles*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('master-vehicles*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Vehicles</span>
                    </a>
                    <a href="{{ route('master-customers.index') }}" data-tooltip="Customers" @if(request()->routeIs('master-customers*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('master-customers*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Customers</span>
                    </a>
                    <a href="{{ route('master-suppliers.index') }}" data-tooltip="Suppliers" @if(request()->routeIs('master-suppliers*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('master-suppliers*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        <span x-show="sidebarOpen" x-cloak class="flex-1">Suppliers</span>
                    </a>
                </div>
            </div>

            {{-- Group 3: Odoo & API --}}
            <div class="pt-1 border-t border-[#DCE7E9]/70 dark:border-[#1D3235]/70">
                <button type="button" x-show="sidebarOpen" x-cloak @click="toggleGroup('odoo')"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 hover:text-[#003D43] dark:hover:text-[#4DD8E0] transition-colors">
                    <span>3. Odoo &amp; API</span>
                    <svg class="w-3.5 h-3.5 transition-transform" :class="openGroups.odoo ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="!sidebarOpen || openGroups.odoo" class="space-y-0.5 mt-0.5">
                    <a href="{{ route('user.api-tokens.index') }}" data-tooltip="My API Tokens" @if(request()->routeIs('user.api-tokens*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('user.api-tokens*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>My API Tokens</span>
                    </a>
                    <a href="/docs/api" target="_blank" data-tooltip="API Docs" class="{{ $navLinkBase }} {{ $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>
                        <span x-show="sidebarOpen" x-cloak class="flex-1">API Docs</span>
                        <span x-show="sidebarOpen" x-cloak class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0]">v2</span>
                    </a>
                    @if(auth()->user()->role === 'admin')
                    <a href="{{ route('admin.api-tokens.index') }}" data-tooltip="All API Tokens" @if(request()->routeIs('admin.api-tokens*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.api-tokens*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>All API Tokens</span>
                    </a>
                    <a href="{{ route('admin.token-requests.index') }}" data-tooltip="Token Requests" @if(request()->routeIs('admin.token-requests*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.token-requests*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg>
                        <span x-show="sidebarOpen" x-cloak class="flex-1">Token Requests</span>
                        @if($pendingTokenRequests > 0)
                        <span x-show="sidebarOpen" x-cloak class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">{{ $pendingTokenRequests }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.api-logs.index') }}" data-tooltip="API Access Logs" @if(request()->routeIs('admin.api-logs*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.api-logs*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>API Access Logs</span>
                    </a>
                    @endif
                </div>
            </div>

            {{-- Group 4: Archive Ops & System (Admin) --}}
            @if(auth()->user()->role === 'admin')
            <div class="pt-1 border-t border-[#DCE7E9]/70 dark:border-[#1D3235]/70">
                <button type="button" x-show="sidebarOpen" x-cloak @click="toggleGroup('system')"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 hover:text-[#003D43] dark:hover:text-[#4DD8E0] transition-colors">
                    <span>4. Ops &amp; System</span>
                    <svg class="w-3.5 h-3.5 transition-transform" :class="openGroups.system ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="!sidebarOpen || openGroups.system" class="space-y-0.5 mt-0.5">
                    <a href="{{ route('admin.backups.index') }}" data-tooltip="Backups & Schedule" @if(request()->routeIs('admin.backups*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.backups*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Backups &amp; Schedule</span>
                    </a>
                    <a href="{{ route('import.index') }}" data-tooltip="Data Import" @if(request()->routeIs('import*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('import*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Data Import</span>
                    </a>
                    <a href="{{ route('admin.users.index') }}" data-tooltip="Users" @if(request()->routeIs('admin.users*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.users*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Users</span>
                    </a>
                    <a href="{{ route('admin.sessions.index') }}" data-tooltip="Sessions" @if(request()->routeIs('admin.sessions*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.sessions*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Sessions</span>
                    </a>
                    <a href="{{ route('admin.audit-logs.index') }}" data-tooltip="Audit Trail" @if(request()->routeIs('admin.audit-logs*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.audit-logs*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Audit Trail</span>
                    </a>
                    <a href="{{ route('admin.login-attempts.index') }}" data-tooltip="Login Attempts" @if(request()->routeIs('admin.login-attempts*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.login-attempts*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Login Attempts</span>
                    </a>
                    <a href="{{ route('admin.log-viewer.index') }}" data-tooltip="Log Viewer" @if(request()->routeIs('admin.log-viewer*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('admin.log-viewer*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Log Viewer</span>
                    </a>
                    <a href="{{ route('settings.index') }}" data-tooltip="Settings" @if(request()->routeIs('settings*')) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ request()->routeIs('settings*') ? $navLinkActive : $navLinkIdle }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Settings</span>
                    </a>
                </div>
            </div>
            @endif

            {{-- Recently Viewed --}}
            <div class="pt-2 border-t border-[#DCE7E9]/70 dark:border-[#1D3235]/70" x-data="recentlyViewed()" x-show="items.length > 0" x-cloak>
                <p x-show="sidebarOpen" class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Recently Viewed</p>
                <div class="space-y-0.5">
                    <template x-for="item in items" :key="item.url">
                        <a :href="item.url" class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-xs transition-colors hover:bg-[#E6F6F7]/60 dark:hover:bg-white/5 text-slate-600 dark:text-slate-400" :title="item.name">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#00A1AA] shrink-0"></span>
                            <span x-show="sidebarOpen" class="truncate font-medium" x-text="item.name"></span>
                        </a>
                    </template>
                </div>
            </div>
            @endif
        </nav>

        {{-- Theme Toggle (fixed contrast in both modes) --}}
        <div class="px-3 py-2.5 border-t border-[#DCE7E9] dark:border-[#1D3235] bg-[#F4F8F9]/60 dark:bg-[#001112]/40 shrink-0">
            <button type="button" @click="darkMode = !darkMode"
                class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-white dark:bg-[#1A1D20] hover:bg-[#E6F6F7] dark:hover:bg-[#252830] border border-[#DCE7E9] dark:border-[#2D3238] rounded-lg text-xs font-bold text-slate-700 dark:text-slate-200 transition-colors shadow-xs">
                <template x-if="darkMode">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-400" fill="currentColor" viewBox="0 0 20 20"><path d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464l-.707-.707a1 1 0 00-1.414 1.414l.707.707a1 1 0 001.414-1.414zm2.12 8.485l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Light Mode</span>
                    </span>
                </template>
                <template x-if="!darkMode">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#003D43]" fill="currentColor" viewBox="0 0 20 20"><path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"/></svg>
                        <span x-show="sidebarOpen" x-cloak>Dark Mode</span>
                    </span>
                </template>
            </button>
        </div>

        {{-- User Footer --}}
        @if(auth()->check())
        <div class="p-2.5 border-t border-[#DCE7E9] dark:border-[#1D3235] shrink-0">
            <div class="flex items-center gap-2.5 px-2 py-1.5">
                <div class="w-8 h-8 bg-[#003D43] text-white rounded-full flex items-center justify-center text-xs font-bold shrink-0 ring-2 ring-[#00A1AA]/40">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div x-show="sidebarOpen" x-cloak class="flex-1 min-w-0">
                    <p class="text-xs font-bold text-slate-800 dark:text-white truncate">{{ auth()->user()->name }}</p>
                    <p class="text-[10px] font-semibold text-[#00A1AA] truncate">{{ auth()->user()->getRoleDisplayName() }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-1">
                @csrf
                <button type="submit" data-tooltip="Logout" class="w-full flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-600 dark:text-slate-400 hover:bg-rose-50 dark:hover:bg-rose-900/20 hover:text-rose-600 dark:hover:text-rose-400 transition-colors">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    <span x-show="sidebarOpen" x-cloak>Logout</span>
                </button>
            </form>
        </div>
        @endif
    </aside>
    @endif

    {{-- Main Content Shell --}}
    <main @if(!request('compact')) :class="sidebarOpen ? 'xl:ml-64' : 'xl:ml-16'" @endif class="hrm-main-content flex-1 flex flex-col transition-all duration-300 min-h-screen ml-0 animate-fade-in-up min-w-0">
        {{-- Topbar (MRFS 2px brand underline in Hartono Teal) --}}
        @if(!request('compact'))
        <header class="sticky top-0 z-30 bg-white/95 dark:bg-[#1A1D20]/95 backdrop-blur-md border-b-2 border-[#00A1AA] px-4 sm:px-6 py-3 flex flex-col md:flex-row items-start md:items-center justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <button @click="mobileSidebarOpen = !mobileSidebarOpen" class="xl:hidden mt-0.5 p-1.5 rounded-lg hover:bg-[#E6F6F7] dark:hover:bg-white/10 text-slate-600 dark:text-slate-300 transition-colors shrink-0" aria-label="Open menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-lg sm:text-xl font-black tracking-tight text-[#003D43] dark:text-white truncate">@yield('title', 'Dashboard')</h1>
                        <span class="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#E6F6F7] dark:bg-[#00A1AA]/15 text-[#003D43] dark:text-[#4DD8E0] border border-[#00A1AA]/25">
                            Pre-Odoo &le; 31 Oct 2026
                        </span>
                    </div>
                    @hasSection('breadcrumb')
                        <div class="mt-0.5">@yield('breadcrumb')</div>
                    @elseif(View::hasSection('subtitle'))
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">@yield('subtitle')</p>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2.5 w-full md:w-auto">
                {{-- Upgraded Global Search (Ctrl+K) with cross-menu quick jumps --}}
                <div x-data="{
                    query: '',
                    results: null,
                    loading: false,
                    open: false,
                    async search() {
                        if (this.query.length < 2) {
                            this.results = null;
                            this.open = false;
                            return;
                        }
                        this.loading = true;
                        this.open = true;
                        try {
                            let res = await fetch('/api/global-search?q=' + encodeURIComponent(this.query));
                            this.results = await res.json();
                        } catch (e) {
                            console.error(e);
                        } finally {
                            this.loading = false;
                        }
                    }
                }"
                @click.away="open = false"
                class="relative flex-1 md:w-80 lg:w-96 z-50">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                        <input type="text" x-ref="globalSearch" x-model.debounce.300ms="query" @input="search" @focus="query.length >= 2 ? open = true : null"
                            class="block w-full pl-9 pr-14 py-2 border border-[#DCE7E9] dark:border-[#2D3238] rounded-xl text-sm bg-[#F4F8F9] dark:bg-[#001112] text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#00A1AA] focus:border-[#00A1AA] transition-all"
                            placeholder="Search VIN, plate, customer, invoice..."
                            aria-label="Global search">
                        <span x-show="!loading" class="hidden sm:inline-flex items-center absolute inset-y-0 right-2 my-auto h-5 px-1.5 rounded border border-slate-300 dark:border-slate-600 text-[10px] font-mono text-slate-400">Ctrl+K</span>
                        <div x-show="loading" x-cloak class="absolute inset-y-0 right-0 flex items-center pr-3">
                            <svg class="animate-spin h-4 w-4 text-[#00A1AA]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        </div>
                    </div>

                    <div x-show="open && results" x-cloak
                        x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="transform opacity-0 scale-95"
                        x-transition:enter-end="transform opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="transform opacity-100 scale-100"
                        x-transition:leave-end="transform opacity-0 scale-95"
                        class="absolute mt-2 w-full md:w-[32rem] right-0 bg-white dark:bg-[#1A1D20] rounded-xl shadow-2xl border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden">
                        <div class="max-h-96 overflow-y-auto p-2 space-y-3">
                            {{-- Vehicles with quick-jump pills --}}
                            <div x-show="results?.vehicles?.length > 0">
                                <h3 class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Vehicles</h3>
                                <ul class="space-y-1">
                                    <template x-for="v in results?.vehicles" :key="'v'+v.id">
                                        <li class="px-3 py-2 rounded-lg hover:bg-[#E6F6F7]/50 dark:hover:bg-white/5 transition-colors">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <a :href="'/master-vehicles/' + v.id" class="text-sm font-bold text-[#003D43] dark:text-white hover:text-[#00A1AA] truncate block">
                                                        <span x-text="v.registration_no || '(No Plate)'"></span>
                                                        <span class="ml-1.5 text-xs font-normal text-slate-500" x-text="v.description"></span>
                                                    </a>
                                                    <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate" x-text="v.chassis_no"></p>
                                                </div>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <a :href="'/master-vehicles/' + v.id" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-[#00A1AA] hover:text-white transition-colors">Profile</a>
                                                    <a x-show="v.chassis_no" :href="'/service-history?chasn=' + encodeURIComponent(v.chassis_no)" class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] hover:bg-[#00A1AA] hover:text-white transition-colors">History</a>
                                                    <a x-show="v.chassis_no" :href="'/labour-search?chassis=' + encodeURIComponent(v.chassis_no)" class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-600 hover:text-white transition-colors">Labour</a>
                                                </div>
                                            </div>
                                        </li>
                                    </template>
                                </ul>
                            </div>

                            {{-- Customers --}}
                            <div x-show="results?.customers?.length > 0">
                                <h3 class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Customers</h3>
                                <ul class="space-y-1">
                                    <template x-for="c in results?.customers" :key="'c'+c.id">
                                        <li>
                                            <a :href="'/master-customers/' + c.id" class="block px-3 py-2 rounded-lg hover:bg-[#E6F6F7]/50 dark:hover:bg-white/5 transition-colors">
                                                <p class="text-sm font-bold text-[#003D43] dark:text-white" x-text="c.name || c.company_name || '(No Name)'"></p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400" x-text="[c.email, c.telp_1].filter(Boolean).join(' • ')"></p>
                                            </a>
                                        </li>
                                    </template>
                                </ul>
                            </div>

                            {{-- Service Invoices --}}
                            <div x-show="results?.histories?.length > 0">
                                <h3 class="px-3 py-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Service Invoices</h3>
                                <ul class="space-y-1">
                                    <template x-for="h in results?.histories" :key="'h'+h.id">
                                        <li>
                                            <a :href="h.CHASN ? ('/service-history?chasn=' + encodeURIComponent(h.CHASN)) : (h.vehicle_id ? ('/master-vehicles/' + h.vehicle_id) : '#')"
                                                class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg hover:bg-[#E6F6F7]/50 dark:hover:bg-white/5 transition-colors">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-mono font-bold text-[#003D43] dark:text-white" x-text="h.CINVN"></p>
                                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                        <span class="font-mono" x-text="h.vehicle?.registration_no || h.CHASN || '-'"></span>
                                                        <span x-show="h.DRECV || h.DINVN"> &bull; <span x-text="(h.DRECV || h.DINVN || '').substring(0, 10)"></span></span>
                                                    </p>
                                                </div>
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#E6F6F7] dark:bg-[#00A1AA]/20 text-[#003D43] dark:text-[#4DD8E0] shrink-0">Open History</span>
                                            </a>
                                        </li>
                                    </template>
                                </ul>
                            </div>

                            <div x-show="!loading && (!results?.customers?.length && !results?.vehicles?.length && !results?.histories?.length)" class="px-3 py-6 text-center text-sm text-slate-500">
                                No results found for "<span class="font-bold" x-text="query"></span>".
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Notification Bell (admin only) --}}
                @if(auth()->check() && auth()->user()->role === 'admin')
                <div x-data="notifBell()" class="relative shrink-0" @click.away="open = false">
                    <button @click="toggle" class="relative p-2 rounded-lg hover:bg-[#E6F6F7] dark:hover:bg-white/10 transition-colors" aria-label="Notifications" title="Notifications">
                        <svg class="w-5 h-5 text-slate-600 dark:text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span x-show="unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread"
                            class="absolute -top-1 -right-1 flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold"></span>
                    </button>

                    <div x-show="open" x-cloak
                        class="absolute right-0 mt-2 w-80 bg-white dark:bg-[#1A1D20] rounded-xl shadow-2xl border border-[#DCE7E9] dark:border-[#2D3238] overflow-hidden z-50">
                        <div class="px-4 py-3 border-b border-[#DCE7E9] dark:border-[#2D3238] flex items-center justify-between">
                            <span class="font-bold text-sm text-[#003D43] dark:text-white">Notifications</span>
                            <button @click="markAllRead" class="text-xs font-semibold text-[#00A1AA] hover:underline">Mark all read</button>
                        </div>
                        <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 dark:divide-[#2D3238]">
                            <template x-if="notifications.length === 0">
                                <p class="px-4 py-6 text-sm text-center text-slate-400">No notifications</p>
                            </template>
                            <template x-for="n in notifications" :key="n.id">
                                <div :class="n.read_at ? 'opacity-60' : ''" class="px-4 py-3 hover:bg-[#F4F8F9] dark:hover:bg-white/5 transition-colors">
                                    <p class="text-sm font-semibold text-slate-800 dark:text-white" x-text="n.title"></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5" x-text="n.body"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
                @endif
            </div>
        </header>
        @endif

        {{-- Flash Messages (dispatched as toasts) --}}
        @if(session('success'))
            <div id="flash-success" data-message="{{ session('success') }}" class="hidden"></div>
        @endif
        @if(session('error'))
            <div id="flash-error" data-message="{{ session('error') }}" class="hidden"></div>
        @endif

        {{-- Page Content --}}
        <div class="flex-1 p-4 sm:p-6">
            @yield('content')
        </div>

        {{-- Branded Footer (MRFS pattern) --}}
        @if(!request('compact'))
        <footer class="mt-auto border-t border-[#DCE7E9] dark:border-[#1D3235] bg-white/80 dark:bg-[#0C1819]/80 px-4 sm:px-6 py-3.5 text-xs text-slate-500 dark:text-slate-400">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-2">
                <div class="font-semibold text-[#003D43] dark:text-slate-300">
                    &copy; {{ date('Y') }} PT Hartono Raya Motor Group &mdash; HRM Master Data Hub
                </div>
                <div class="flex items-center gap-2 text-[11px]">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-[#003D43] text-white font-bold border border-[#00A1AA]">
                        Pre-Odoo Archive &le; 31 Oct 2026
                    </span>
                    <span>&bull;</span>
                    <span>Odoo Live &ge; 1 Nov 2026</span>
                </div>
            </div>
        </footer>
        @endif

        <x-ui.toasts />
    </main>

    @if(!request('compact'))
        <x-ui.mobile-bottom-nav />
    @endif

@stack('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (window.Alpine) {
            window.Alpine.start();
        }
        const flashSuccess = document.getElementById('flash-success');
        const flashError = document.getElementById('flash-error');
        if (flashSuccess) {
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message: flashSuccess.dataset.message } }));
        }
        if (flashError) {
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: flashError.dataset.message } }));
        }
    });

    window.showToast = function(type, message) {
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: type, message: message } }));
    };

    function recentlyViewed() {
        return {
            items: [],
            init() {
                try {
                    this.items = JSON.parse(localStorage.getItem('recently_viewed')) || [];
                } catch (e) {
                    this.items = [];
                }
            }
        };
    }

    function notifBell() {
        return {
            open: false,
            unread: 0,
            notifications: [],
            async toggle() {
                this.open = !this.open;
                if (this.open) await this.load();
            },
            async load() {
                try {
                    const r = await fetch('{{ route('notifications.index') }}', {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    this.notifications = await r.json();
                    this.unread = this.notifications.filter(n => !n.read_at).length;
                } catch (e) {}
            },
            async markAllRead() {
                await fetch('{{ route('notifications.read-all') }}', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    }
                });
                this.notifications = this.notifications.map(n => ({ ...n, read_at: new Date().toISOString() }));
                this.unread = 0;
            },
            init() {
                this.load();
                setInterval(() => this.load(), 60000);
            },
        };
    }
</script>
</body>
</html>
