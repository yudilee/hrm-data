<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ArchiveMetadata
{
    /**
     * Full read-only archive metadata for the ops health endpoint.
     * Only successful query results are cached, so a transient DB failure is
     * not masked as null metrics for a full minute.
     */
    public function status(): array
    {
        $cached = Cache::get('health:archive_metadata');

        if (is_array($cached)) {
            return $cached;
        }

        $status = [
            'archive_cutover_date' => config('archive.cutover_date'),
            'archive_end_date' => config('archive.archive_end_date'),
            'service_history_count' => null,
            'service_history_max_date' => null,
            'last_backup_at' => null,
        ];

        $ok = false;

        try {
            $status['service_history_count'] = (int) DB::table('service_histories')->count();
            $maxDate = DB::table('service_histories')->max('DINVN');
            $status['service_history_max_date'] = $maxDate ? substr((string) $maxDate, 0, 10) : null;
            $status['last_backup_at'] = DB::table('backup_logs')->max('created_at');
            $ok = true;
        } catch (\Throwable $e) {
            Log::warning('Archive metadata query failed', ['error' => $e->getMessage()]);
        }

        if ($ok) {
            Cache::put('health:archive_metadata', $status, 60);
        }

        return $status;
    }

    /**
     * Minimal metadata for the unauthenticated liveness probe: no counts,
     * backup timestamps, or database queries.
     */
    public function publicStatus(): array
    {
        return [
            'archive_cutover_date' => config('archive.cutover_date'),
            'archive_end_date' => config('archive.archive_end_date'),
        ];
    }
}
