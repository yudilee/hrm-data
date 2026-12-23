<div
    x-data="{ open: false }"
    x-on:keydown.escape.window="open = false"
    class="mb-6"
>
    <button
        @click="open = !open"
        {{ $trigger->attributes->merge(['class' => 'inline-flex items-center gap-1.5 text-xs font-medium text-[#00757C] dark:text-[#4DD8E0] hover:text-[#003D43] dark:hover:text-white transition-colors']) }}
    >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        {{ $trigger->attributes->get('label') ?? 'Help & Tips' }}
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-2"
        class="mt-3 rounded-xl bg-[#E6F6F7]/70 dark:bg-[#00A1AA]/10 border border-[#00A1AA]/25 p-4"
    >
        <div class="text-sm text-slate-700 dark:text-slate-300 leading-relaxed prose-sm prose-headings:text-[#003D43] dark:prose-headings:text-white prose-a:text-[#00757C] dark:prose-a:text-[#4DD8E0]">
            {{ $slot }}
        </div>
    </div>
</div>
