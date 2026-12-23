<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#003D43">
    <title>Sign In — {{ config('app.name', 'HRM Master Data Hub') }} | Hartono Group</title>
    <link rel="icon" href="{{ asset('images/logo-dark.png') }}">

    {{-- Prevent dark/light mode flicker before paint (default: light) --}}
    <script>
        (function () {
            try {
                const theme = localStorage.getItem('theme') || 'light';
                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                    document.documentElement.style.colorScheme = 'dark';
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.style.colorScheme = 'light';
                }
            } catch (e) {}
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Lato:wght@300;400;700;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }
        @keyframes pulseSlow {
            0%, 100% { opacity: 0.45; transform: scale(1); }
            50% { opacity: 0.72; transform: scale(1.06); }
        }
        .orb-animate {
            animation: pulseSlow 10s ease-in-out infinite;
        }
        @media (prefers-reduced-motion: reduce) {
            .orb-animate {
                animation: none !important;
            }
        }
    </style>
</head>
<body class="min-h-screen font-sans bg-[#F4F8F9] text-slate-800 dark:bg-[#001112] dark:text-slate-100 selection:bg-[#00A1AA] selection:text-white transition-colors duration-300">
    <div
        x-data="{
            isDark: document.documentElement.classList.contains('dark'),
            showPassword: false,
            submitting: false,
            clockTime: '',
            clockDate: '',
            toggleTheme() {
                this.isDark = !this.isDark;
                document.documentElement.classList.toggle('dark', this.isDark);
                document.documentElement.style.colorScheme = this.isDark ? 'dark' : 'light';
                try {
                    localStorage.setItem('theme', this.isDark ? 'dark' : 'light');
                } catch (e) {}
            },
            updateClock() {
                const now = new Date();
                this.clockTime = new Intl.DateTimeFormat('en-GB', {
                    timeZone: 'Asia/Jakarta',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false
                }).format(now) + ' WIB';
                this.clockDate = new Intl.DateTimeFormat('id-ID', {
                    timeZone: 'Asia/Jakarta',
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                }).format(now);
            }
        }"
        x-init="updateClock(); setInterval(() => updateClock(), 1000)"
        class="relative min-h-screen w-full overflow-hidden flex flex-col lg:flex-row"
    >
        {{-- Ambient Background Orbs (Hartono Teal) --}}
        <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
            <div class="orb-animate absolute -top-28 -left-24 w-[28rem] h-[28rem] rounded-full bg-[#00A1AA]/15 dark:bg-[#00A1AA]/25 blur-3xl"></div>
            <div class="orb-animate absolute top-1/3 left-1/3 w-[22rem] h-[22rem] rounded-full bg-[#003D43]/12 dark:bg-[#00757C]/25 blur-3xl" style="animation-delay: 2.5s;"></div>
            <div class="orb-animate absolute -bottom-28 -right-24 w-[30rem] h-[30rem] rounded-full bg-[#4DD8E0]/20 dark:bg-[#003D43]/50 blur-3xl" style="animation-delay: 5s;"></div>
            <div class="absolute inset-0 bg-[radial-gradient(rgba(0,61,67,0.06)_1px,transparent_1px)] dark:bg-[radial-gradient(rgba(77,216,224,0.07)_1px,transparent_1px)] [background-size:24px_24px]"></div>
        </div>

        {{-- Floating Light / Dark Mode Switcher (top-right) --}}
        <div class="fixed top-5 right-5 z-30">
            <button
                type="button"
                @click="toggleTheme()"
                title="Switch Light / Dark Mode"
                aria-label="Toggle theme"
                class="inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-xs font-bold shadow-md backdrop-blur-md transition-all duration-200 cursor-pointer
                       bg-white/90 text-[#003D43] border border-[#00A1AA]/40 hover:bg-white hover:border-[#00A1AA]
                       dark:bg-[#0C1819]/90 dark:text-[#E6F6F7] dark:border-[#00A1AA]/50 dark:hover:bg-[#1A2D30]"
            >
                <svg x-show="isDark" x-cloak class="w-4 h-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <svg x-show="!isDark" class="w-4 h-4 text-[#00757C]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
                <span x-text="isDark ? 'Light' : 'Dark'">Dark</span>
            </button>
        </div>

        {{-- LEFT HERO PANEL (58% on Desktop) --}}
        <section class="relative z-10 hidden lg:flex lg:w-7/12 flex-col justify-between px-12 xl:px-16 py-10 border-r border-[#003D43]/12 dark:border-[#00A1AA]/25 bg-gradient-to-br from-white/70 via-[#E6F6F7]/45 to-[#F4F8F9]/75 dark:from-[#062023]/85 dark:via-[#00181B]/90 dark:to-[#001112]/95 backdrop-blur-sm">
            {{-- Top Brand Header --}}
            <div class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="h-14 px-4 rounded-2xl bg-white/95 dark:bg-[#0C1819] border border-[#00A1AA]/35 shadow-lg flex items-center justify-center shrink-0">
                        <img src="{{ asset('images/logo-light.png') }}" alt="Hartono Group" class="h-9 w-auto object-contain dark:hidden">
                        <img src="{{ asset('images/logo-dark.png') }}" alt="Hartono Group" class="h-9 w-auto object-contain hidden dark:block">
                    </div>
                    <div>
                        <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-[0.16em] bg-[#003D43]/10 text-[#003D43] dark:bg-[#00A1AA]/20 dark:text-[#4DD8E0] border border-[#00A1AA]/30">
                            PT Hartono Raya Motor Group &bull; Pre-Odoo Archive
                        </div>
                        <div class="text-lg font-black tracking-tight text-[#003D43] dark:text-white mt-1">
                            HRM Master Data Hub
                        </div>
                    </div>
                </div>

                <div class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-bold bg-emerald-500/10 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300 border border-emerald-500/30 shrink-0">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                    </span>
                    Archive &amp; API v2 Online
                </div>
            </div>

            {{-- Hero Headline & 2x2 Capability Matrix --}}
            <div class="my-auto py-8 max-w-2xl">
                <h1 class="text-4xl xl:text-5xl font-black tracking-tight leading-[1.2] text-[#00282C] dark:text-white">
                    Pre-Odoo Archive &amp;
                    <span class="block mt-1 pb-2 leading-[1.25] bg-gradient-to-r from-[#003D43] via-[#00757C] to-[#00A1AA] dark:from-[#4DD8E0] dark:via-[#00A1AA] dark:to-[#E6F6F7] bg-clip-text text-transparent">
                        Master Data Hub.
                    </span>
                </h1>

                <p class="mt-2 text-base text-slate-600 dark:text-slate-300 leading-relaxed max-w-xl">
                    Authoritative FoxPro DMS archive through <strong class="font-bold text-[#003D43] dark:text-[#4DD8E0]">31 Oct 2026</strong> (Odoo cutover <span class="font-mono text-sm font-bold">1 Nov 2026</span>) serving vehicle master, customer records, service history, and RTS labour codes.
                </p>

                {{-- 2x2 Capability Cards --}}
                <div class="mt-8 grid grid-cols-2 gap-4">
                    <div class="group rounded-2xl p-4 bg-white/80 dark:bg-[#0C1819]/80 border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm hover:border-[#00A1AA] dark:hover:border-[#4DD8E0] transition-all duration-200">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#003D43] to-[#00757C] text-white flex items-center justify-center shadow-sm mb-3">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h3 class="text-sm font-black text-[#003D43] dark:text-white">Pre-Odoo Service History</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">7 FoxPro DMS branches archived through 31 Oct 2026 (HRMSBY, HRMJKT, HRMDPS, HRMBDG, HRMMDN).</p>
                    </div>

                    <div class="group rounded-2xl p-4 bg-white/80 dark:bg-[#0C1819]/80 border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm hover:border-[#00A1AA] dark:hover:border-[#4DD8E0] transition-all duration-200">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#00757C] to-[#00A1AA] text-white flex items-center justify-center shadow-sm mb-3">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                        </div>
                        <h3 class="text-sm font-black text-[#003D43] dark:text-white">Master Vehicle &amp; Customer</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">Unified VIN/chassis, plate, and customer directory with instant cross-menu lookup.</p>
                    </div>

                    <div class="group rounded-2xl p-4 bg-white/80 dark:bg-[#0C1819]/80 border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm hover:border-[#00A1AA] dark:hover:border-[#4DD8E0] transition-all duration-200">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#005B63] to-[#00A1AA] text-white flex items-center justify-center shadow-sm mb-3">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <h3 class="text-sm font-black text-[#003D43] dark:text-white">RTS Labour Code Catalog</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">Search 444k+ Mercedes-Benz &amp; Daimler RTS operation codes by model prefix or chassis.</p>
                    </div>

                    <div class="group rounded-2xl p-4 bg-white/80 dark:bg-[#0C1819]/80 border border-[#DCE7E9] dark:border-[#2D3238] shadow-sm hover:border-[#00A1AA] dark:hover:border-[#4DD8E0] transition-all duration-200">
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#003D43] to-[#00A1AA] text-white flex items-center justify-center shadow-sm mb-3">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                            </svg>
                        </div>
                        <h3 class="text-sm font-black text-[#003D43] dark:text-white">One-Way Odoo Integration</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">Signed read-only history viewer &amp; Sanctum REST API v2 feeding Odoo Job Cards.</p>
                    </div>
                </div>
            </div>

            {{-- Bottom Live Clock & Archive Footer --}}
            <div class="flex items-center justify-between gap-4 pt-6 border-t border-[#003D43]/12 dark:border-[#00A1AA]/25 text-xs">
                <div class="flex items-center gap-3">
                    <span class="font-mono text-sm font-bold text-[#003D43] dark:text-[#4DD8E0]" x-text="clockTime">--:--:-- WIB</span>
                    <span class="text-slate-300 dark:text-slate-600">&bull;</span>
                    <span class="font-semibold text-slate-600 dark:text-slate-300" x-text="clockDate">Hartono Group</span>
                </div>
                <div class="inline-flex items-center gap-1.5 font-semibold text-slate-600 dark:text-slate-300">
                    <svg class="w-4 h-4 text-[#00A1AA] dark:text-[#4DD8E0]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span>Data as of 31 Oct 2026 &bull; Cutover 1 Nov 2026</span>
                </div>
            </div>
        </section>

        {{-- RIGHT AUTHENTICATION CARD PANEL (42% on Desktop, Full on Mobile) --}}
        <main class="relative z-10 flex-1 flex flex-col justify-center items-center px-5 py-12 sm:px-8">
            {{-- Mobile-only Centered Brand Header --}}
            <div class="lg:hidden text-center mb-7">
                <div class="mx-auto inline-flex h-16 px-5 rounded-2xl bg-white dark:bg-[#0C1819] border border-[#00A1AA]/40 shadow-lg items-center justify-center mb-3">
                    <img src="{{ asset('images/logo-light.png') }}" alt="Hartono Group" class="h-9 w-auto object-contain dark:hidden">
                    <img src="{{ asset('images/logo-dark.png') }}" alt="Hartono Group" class="h-9 w-auto object-contain hidden dark:block">
                </div>
                <div class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#00A1AA]">
                    Pre-Odoo Archive &bull; Hartono Group
                </div>
                <h1 class="text-xl font-black text-[#003D43] dark:text-white mt-0.5">
                    HRM Master Data Hub
                </h1>
            </div>

            {{-- Elevated Auth Card --}}
            <div class="w-full max-w-md rounded-3xl bg-white/95 dark:bg-[#0C1819]/95 backdrop-blur-xl border border-[#DCE7E9] dark:border-[#2D3238] shadow-2xl shadow-[#003D43]/10 dark:shadow-black/50 p-7 sm:p-9">
                {{-- Desktop Card Top Bar --}}
                <div class="hidden lg:flex items-center justify-between pb-5 mb-6 border-b border-[#DCE7E9] dark:border-[#2D3238]">
                    <div class="flex items-center gap-2.5">
                        <img src="{{ asset('images/logo-light.png') }}" alt="Hartono Group" class="h-6 w-auto object-contain dark:hidden">
                        <img src="{{ asset('images/logo-dark.png') }}" alt="Hartono Group" class="h-6 w-auto object-contain hidden dark:block">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-[#003D43] dark:text-[#E6F6F7]">
                            Master Data Hub
                        </span>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#E6F6F7] text-[#003D43] dark:bg-[#00A1AA]/20 dark:text-[#4DD8E0] border border-[#00A1AA]/30">
                        Portal Internal
                    </span>
                </div>

                {{-- Form Heading --}}
                <div class="mb-6">
                    <h2 class="text-2xl font-black tracking-tight text-[#003D43] dark:text-white">
                        Sign In
                    </h2>
                    <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">
                        Sign in with your HRM Master Data Hub or LDAP account.
                    </p>
                </div>

                {{-- Error Alert Banner --}}
                @if ($errors->any())
                    <div class="mb-5 rounded-2xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800/70 px-4 py-3 text-xs font-semibold text-rose-800 dark:text-rose-200 flex items-start gap-2.5">
                        <svg class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div class="space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Warning Banner --}}
                @if (session('warning'))
                    <div class="mb-5 rounded-2xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800/70 px-4 py-3 text-xs font-semibold text-amber-800 dark:text-amber-200 flex items-start gap-2.5">
                        <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <div>{{ session('warning') }}</div>
                    </div>
                @endif

                {{-- Login Form --}}
                <form method="POST" action="{{ route('login') }}" @submit="submitting = true" class="space-y-5">
                    @csrf

                    {{-- Email / Username Field --}}
                    <div>
                        <label for="email" class="block text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#003D43] dark:text-[#4DD8E0] mb-2">
                            Email or Username
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#00757C]/70 dark:text-[#4DD8E0]/70">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207" />
                                </svg>
                            </span>
                            <input
                                id="email"
                                name="email"
                                type="text"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="nama@hartonomotor-group.com"
                                class="w-full rounded-xl pl-10 pr-4 py-3 text-sm font-medium transition-all duration-150 outline-none
                                       bg-[#F4F8F9] text-slate-900 placeholder-slate-400 border border-[#DCE7E9]
                                       focus:bg-white focus:border-[#00A1AA] focus:ring-4 focus:ring-[#00A1AA]/15
                                       dark:bg-[#001112]/80 dark:text-white dark:placeholder-slate-500 dark:border-[#2D3238]
                                       dark:focus:bg-[#001112] dark:focus:border-[#4DD8E0] dark:focus:ring-[#00A1AA]/20"
                            />
                        </div>
                    </div>

                    {{-- Password Field --}}
                    <div>
                        <label for="password" class="block text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#003D43] dark:text-[#4DD8E0] mb-2">
                            Password
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#00757C]/70 dark:text-[#4DD8E0]/70">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                            </span>
                            <input
                                id="password"
                                name="password"
                                :type="showPassword ? 'text' : 'password'"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••"
                                class="w-full rounded-xl pl-10 pr-11 py-3 text-sm font-medium transition-all duration-150 outline-none
                                       bg-[#F4F8F9] text-slate-900 placeholder-slate-400 border border-[#DCE7E9]
                                       focus:bg-white focus:border-[#00A1AA] focus:ring-4 focus:ring-[#00A1AA]/15
                                       dark:bg-[#001112]/80 dark:text-white dark:placeholder-slate-500 dark:border-[#2D3238]
                                       dark:focus:bg-[#001112] dark:focus:border-[#4DD8E0] dark:focus:ring-[#00A1AA]/20"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                aria-label="Toggle Password Visibility"
                                class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-[#003D43] dark:text-slate-500 dark:hover:text-[#4DD8E0] transition cursor-pointer"
                            >
                                <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    {{-- Remember Me & API Request Link --}}
                    <div class="flex items-center justify-between text-xs pt-0.5">
                        <label for="remember" class="inline-flex items-center gap-2 cursor-pointer select-none font-semibold text-slate-600 dark:text-slate-300">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                class="w-4 h-4 rounded border-[#DCE7E9] accent-[#00A1AA] focus:ring-[#00A1AA] dark:border-[#2D3238] dark:bg-[#001112]"
                            />
                            <span>Remember me</span>
                        </label>
                        <a href="{{ route('api-request.form') }}" class="font-bold text-[#00757C] hover:text-[#003D43] dark:text-[#4DD8E0] dark:hover:text-white transition">
                            Request API Access &rarr;
                        </a>
                    </div>

                    {{-- Submit Button --}}
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="w-full relative inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-sm font-black tracking-wide text-white shadow-lg shadow-[#003D43]/25 cursor-pointer
                               bg-gradient-to-r from-[#003D43] via-[#00757C] to-[#00A1AA]
                               hover:brightness-110 active:scale-[0.99] focus:outline-none focus:ring-4 focus:ring-[#00A1AA]/30
                               disabled:opacity-75 disabled:cursor-wait transition-all duration-150"
                    >
                        <svg x-show="submitting" x-cloak class="animate-spin -ml-1 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span x-show="!submitting">Sign In to Workspace</span>
                        <span x-show="submitting" x-cloak>Signing in...</span>
                        <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                    </button>
                </form>
            </div>

            {{-- Version & Attribution Footer --}}
            <div class="mt-6 flex flex-col sm:flex-row items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/85 dark:bg-[#0C1819]/85 border border-[#DCE7E9] dark:border-[#2D3238] font-bold text-[#003D43] dark:text-[#4DD8E0]">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#00A1AA]"></span>
                    HRM Master Data Hub &bull; Pre-Odoo Archive
                </span>
                <span class="font-semibold">
                    &copy; {{ date('Y') }} PT Hartono Raya Motor Group
                </span>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (window.Alpine) {
                window.Alpine.start();
            }
        });
    </script>
</body>
</html>
