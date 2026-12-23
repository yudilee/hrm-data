<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OdooDashboardController extends Controller
{
    public function index()
    {
        $overview = Cache::remember('dashboard_archive_overview', 300, function () {
            $buildStats = function (string $table): array {
                $row = DB::table($table)
                    ->selectRaw("
                        COUNT(*) as total,
                        SUM(CASE WHEN sync_status = 'synced'  THEN 1 ELSE 0 END) as synced,
                        SUM(CASE WHEN sync_status = 'pending' THEN 1 ELSE 0 END) as pending,
                        SUM(CASE WHEN sync_status = 'failed'  THEN 1 ELSE 0 END) as failed
                    ")
                    ->first();

                return [
                    'total' => (int) ($row->total ?? 0),
                    'synced' => (int) ($row->synced ?? 0),
                    'pending' => (int) ($row->pending ?? 0),
                    'failed' => (int) ($row->failed ?? 0),
                ];
            };

            $stats = [
                'customers' => $buildStats('master_customers'),
                'vehicles' => $buildStats('master_vehicles'),
                'service_history' => $buildStats('service_histories'),
            ];

            $labourTotal = 0;
            $customLabourTotal = 0;
            $supersessionTotal = 0;
            $supplierTotal = 0;
            try {
                $labourTotal = (int) DB::table('labour_codes')->count();
            } catch (\Throwable $e) {
            }
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('custom_labour_codes')) {
                    $customLabourTotal = (int) DB::table('custom_labour_codes')->whereNull('deleted_at')->count();
                }
            } catch (\Throwable $e) {
            }
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('supersessions')) {
                    $supersessionTotal = (int) DB::table('supersessions')->count();
                }
            } catch (\Throwable $e) {
            }
            try {
                $supplierTotal = (int) DB::table('master_suppliers')->count();
            } catch (\Throwable $e) {
            }

            $historyLinkRow = DB::table('service_histories')
                ->selectRaw('SUM(CASE WHEN customer_id IS NOT NULL THEN 1 ELSE 0 END) as linked, SUM(CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END) as unlinked, MAX(DINVN) as max_date')
                ->first();

            $branchRows = DB::table('service_histories')
                ->selectRaw('source, COUNT(*) as count, MIN(DINVN) as min_date, MAX(DINVN) as max_date')
                ->whereNotNull('source')
                ->where('source', '!=', '')
                ->groupBy('source')
                ->orderBy('source')
                ->get()
                ->map(fn ($r) => [
                    'source' => (string) $r->source,
                    'count' => (int) $r->count,
                    'min_date' => $r->min_date ? substr((string) $r->min_date, 0, 10) : null,
                    'max_date' => $r->max_date ? substr((string) $r->max_date, 0, 10) : null,
                ])
                ->all();

            $apiPulse = [
                'total_24h' => 0,
                'errors_24h' => 0,
                'recent_logs' => [],
            ];
            try {
                $since = now()->subHours(24);
                $pulseRow = DB::table('api_access_logs')
                    ->where('created_at', '>=', $since)
                    ->selectRaw('COUNT(*) as total, SUM(CASE WHEN response_status >= 400 THEN 1 ELSE 0 END) as errors')
                    ->first();

                $recentLogs = DB::table('api_access_logs')
                    ->orderByDesc('id')
                    ->limit(6)
                    ->get(['method', 'path', 'token_name', 'ip_address', 'response_status', 'response_time_ms', 'created_at'])
                    ->map(fn ($l) => [
                        'method' => (string) $l->method,
                        'path' => (string) $l->path,
                        'token_name' => $l->token_name,
                        'ip_address' => (string) $l->ip_address,
                        'response_status' => (int) $l->response_status,
                        'response_time_ms' => (int) ($l->response_time_ms ?? 0),
                        'created_at' => (string) $l->created_at,
                    ])
                    ->all();

                $apiPulse = [
                    'total_24h' => (int) ($pulseRow->total ?? 0),
                    'errors_24h' => (int) ($pulseRow->errors ?? 0),
                    'recent_logs' => $recentLogs,
                ];
            } catch (\Throwable $e) {
            }

            $backups = [];
            $schedule = null;
            try {
                $backups = DB::table('backup_logs')
                    ->orderByDesc('created_at')
                    ->limit(4)
                    ->get(['filename', 'size', 'created_at', 'created_by'])
                    ->map(fn ($b) => [
                        'filename' => (string) $b->filename,
                        'size' => (int) ($b->size ?? 0),
                        'created_at' => (string) $b->created_at,
                        'created_by' => $b->created_by,
                    ])
                    ->all();

                $schedRow = DB::table('backup_schedules')->first();
                if ($schedRow) {
                    $schedule = [
                        'enabled' => (bool) $schedRow->enabled,
                        'frequency' => (string) ($schedRow->frequency ?? 'daily'),
                        'time' => (string) ($schedRow->time ?? '02:00'),
                    ];
                }
            } catch (\Throwable $e) {
            }

            $pendingTokenRequests = 0;
            try {
                $pendingTokenRequests = (int) DB::table('token_requests')->where('status', 'pending')->count();
            } catch (\Throwable $e) {
            }

            return [
                'stats' => $stats,
                'totals' => [
                    'service_histories' => $stats['service_history']['total'],
                    'vehicles' => $stats['vehicles']['total'],
                    'customers' => $stats['customers']['total'],
                    'labour_codes' => $labourTotal,
                    'custom_labour_codes' => $customLabourTotal,
                    'supersessions' => $supersessionTotal,
                    'suppliers' => $supplierTotal,
                    'linked_histories' => (int) ($historyLinkRow->linked ?? 0),
                    'unlinked_histories' => (int) ($historyLinkRow->unlinked ?? 0),
                ],
                'archive' => [
                    'cutover_date' => config('archive.cutover_date', '2026-11-01'),
                    'archive_end_date' => config('archive.archive_end_date', '2026-10-31'),
                    'max_date' => $historyLinkRow?->max_date ? substr((string) $historyLinkRow->max_date, 0, 10) : null,
                ],
                'branches' => $branchRows,
                'api_pulse' => $apiPulse,
                'backups' => $backups,
                'schedule' => $schedule,
                'pending_token_requests' => $pendingTokenRequests,
            ];
        });

        $stats = $overview['stats'];

        return view('dashboard', compact('stats', 'overview'));
    }
}
