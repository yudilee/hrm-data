@if(auth()->check())
    <nav
        aria-label="Mobile Bottom Navigation"
        class="xl:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-[#0C1819]/95 backdrop-blur-md border-t border-[#00A1AA]/30 shadow-[0_-4px_20px_rgba(0,61,67,0.08)]"
        style="padding-bottom: env(safe-area-inset-bottom);"
    >
        <div class="grid grid-cols-5 h-16 max-w-lg mx-auto">
            @php
                $isHome = request()->routeIs('dashboard');
                $isHistory = request()->routeIs('service-history*');
                $isLabour = request()->routeIs('labour-search*');
                $isVehicles = request()->routeIs('master-vehicles*');
            @endphp

            <a
                href="{{ route('dashboard') }}"
                @if($isHome) aria-current="page" @endif
                class="flex flex-col items-center justify-center gap-0.5 text-[10px] font-bold transition {{ $isHome ? 'text-[#00A1AA]' : 'text-slate-500 dark:text-slate-400' }}"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $isHome ? '2.4' : '1.8' }}">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span>Home</span>
                @if($isHome)
                    <span class="w-1 h-1 rounded-full bg-[#00A1AA]"></span>
                @endif
            </a>

            <a
                href="{{ route('service-history.index') }}"
                @if($isHistory) aria-current="page" @endif
                class="flex flex-col items-center justify-center gap-0.5 text-[10px] font-bold transition {{ $isHistory ? 'text-[#00A1AA]' : 'text-slate-500 dark:text-slate-400' }}"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $isHistory ? '2.4' : '1.8' }}">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>History</span>
                @if($isHistory)
                    <span class="w-1 h-1 rounded-full bg-[#00A1AA]"></span>
                @endif
            </a>

            <a
                href="{{ route('labour-search') }}"
                @if($isLabour) aria-current="page" @endif
                class="flex flex-col items-center justify-center gap-0.5 text-[10px] font-bold transition {{ $isLabour ? 'text-[#00A1AA]' : 'text-slate-500 dark:text-slate-400' }}"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $isLabour ? '2.4' : '1.8' }}">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <span>Labour</span>
                @if($isLabour)
                    <span class="w-1 h-1 rounded-full bg-[#00A1AA]"></span>
                @endif
            </a>

            <a
                href="{{ route('master-vehicles.index') }}"
                @if($isVehicles) aria-current="page" @endif
                class="flex flex-col items-center justify-center gap-0.5 text-[10px] font-bold transition {{ $isVehicles ? 'text-[#00A1AA]' : 'text-slate-500 dark:text-slate-400' }}"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $isVehicles ? '2.4' : '1.8' }}">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1" />
                </svg>
                <span>Vehicles</span>
                @if($isVehicles)
                    <span class="w-1 h-1 rounded-full bg-[#00A1AA]"></span>
                @endif
            </a>

            <button
                type="button"
                @click="mobileSidebarOpen = !mobileSidebarOpen"
                aria-label="Toggle Menu"
                class="flex flex-col items-center justify-center gap-0.5 text-[10px] font-bold text-slate-500 dark:text-slate-400 hover:text-[#00A1AA] transition"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                <span>Menu</span>
            </button>
        </div>
    </nav>
@endif
