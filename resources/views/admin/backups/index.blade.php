@extends('layouts.app')

@section('title', 'Database Backups')

@section('breadcrumb')
    <x-ui.breadcrumb :items="[['label' => 'Admin', 'url' => route('admin.users.index')], ['label' => 'Backups']]" />
@endsection

@section('content')
<div class="space-y-6">
    {{-- Create Backup --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-6">
        <x-ui.help-panel>
            <x-slot name="trigger"><span label="Help"></span></x-slot>
            <p class="text-xs">Backups capture the full database state. They are stored locally with gzip compression. The backup scheduler (if enabled in Settings) can auto-prune old backups based on daily/weekly/monthly retention rules.</p>
        </x-ui.help-panel>
        <h3 class="text-lg font-semibold mb-4">Create Backup</h3>
        <form method="POST" action="{{ route('admin.backups.create') }}" class="flex gap-4 items-end">
            @csrf
            <div class="flex-1">
                <label class="block text-sm font-medium text-slate-600 dark:text-slate-400 mb-1">Remark (optional)</label>
                <input type="text" name="remark" placeholder="e.g. Before sync" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
            </div>
            <button type="submit" class="px-6 py-2.5 bg-[#00A1AA] text-white text-sm font-semibold rounded-lg hover:bg-[#008C94] transition-colors whitespace-nowrap cursor-pointer">Create Backup</button>
        </form>
    </div>

    {{-- Restore from File --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-6">
        <h3 class="text-lg font-semibold mb-4">Restore from File</h3>
        <form method="POST" action="{{ route('admin.backups.restore-file') }}" enctype="multipart/form-data" class="flex gap-4 items-end">
            @csrf
            <div class="flex-1">
                <label class="block text-sm font-medium text-slate-600 dark:text-slate-400 mb-1">Backup file (.gz)</label>
                <input type="file" name="backup_file" required accept=".gz" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-lg text-sm file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 dark:file:bg-emerald-900/30 file:text-emerald-700 dark:file:text-emerald-300">
            </div>
            <div>
                <input type="hidden" name="confirm" value="RESTORE">
            </div>
            <x-ui.confirm-modal
                title="Restore Database"
                message="This will replace the current database with the uploaded backup. All current data will be lost. Are you sure?"
                confirmText="Yes, Restore"
            >
                <x-slot name="trigger">
                    <span class="inline-block px-6 py-2.5 bg-amber-600 text-white text-sm font-medium rounded-lg hover:bg-amber-700 transition-colors cursor-pointer">Restore</span>
                </x-slot>
            </x-ui.confirm-modal>
        </form>
    </div>

    {{-- Backups Table --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Filename</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Size</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Created By</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Date</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Remark</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-600 dark:text-slate-400">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                    @forelse($backups as $backup)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                        <td class="px-4 py-3 font-mono text-xs">{{ $backup->filename }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ number_format($backup->size / 1024, 1) }} KB</td>
                        <td class="px-4 py-3">{{ $backup->created_by }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $backup->created_at->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-slate-500 text-xs">{{ $backup->remark ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.backups.download', $backup->filename) }}" class="text-blue-500 hover:text-blue-700 text-xs font-medium">Download</a>

                                <x-ui.confirm-modal
                                    title="Restore Backup"
                                    message="This will replace the current database with backup '{{ $backup->filename }}'. All current data will be lost."
                                    confirmText="Yes, Restore"
                                    formAction="{{ route('admin.backups.restore', $backup->filename) }}"
                                    formMethod="POST"
                                >
                                    <x-slot name="trigger">
                                        <span class="text-amber-500 hover:text-amber-700 text-xs font-medium cursor-pointer">Restore</span>
                                    </x-slot>
                                </x-ui.confirm-modal>

                                <x-ui.confirm-modal
                                    title="Delete Backup"
                                    message="Permanently delete backup '{{ $backup->filename }}'?"
                                    confirmText="Delete"
                                    formAction="{{ route('admin.backups.destroy', $backup->filename) }}"
                                    formMethod="DELETE"
                                >
                                    <x-slot name="trigger">
                                        <span class="text-red-500 hover:text-red-700 text-xs font-medium cursor-pointer">Delete</span>
                                    </x-slot>
                                </x-ui.confirm-modal>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-12">
                            <x-ui.empty-state title="No backups yet" message="Create your first backup to get started.">
                                <x-slot name="icon">
                                    <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/></svg>
                                </x-slot>
                            </x-ui.empty-state>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
