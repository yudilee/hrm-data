<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class ImportSupersessionsJob implements ShouldQueue
{
    use Queueable;

    public const PC_SOURCE_TAG = 'IIDI_PC';

    public int $timeout = 3600;

    public function __construct(public string $filePath) {}

    public function handle(): void
    {
        $outputDir = storage_path('app/private/supersessions');
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $metaPath = $outputDir.'/import_meta.json';
        $this->setProgress(5, 'Extracting supersession XLSB workbook (Phase 1/3)...');
        Log::info('Started supersessions import', ['file' => $this->filePath]);

        $python = file_exists('/opt/venv/bin/python3') ? '/opt/venv/bin/python3' : 'python3';
        $script = base_path('scripts/extract_supersessions_xlsb.py');

        $result = Process::timeout(3600)->run([$python, '-u', $script, $this->filePath, $outputDir]);

        if ($result->failed()) {
            Log::error('Supersessions XLSB extraction failed', [
                'exit_code' => $result->exitCode(),
                'output' => substr($result->output(), -1000),
                'error' => substr($result->errorOutput(), -1000),
            ]);
            $this->setProgress(0, 'Extraction failed. Check application logs for details.', 'failed');

            return;
        }

        $meta = file_exists($metaPath) ? (json_decode((string) file_get_contents($metaPath), true) ?: []) : [];
        $catalog = ($meta['catalog'] ?? 'cv') === 'pc' ? 'pc' : 'cv';
        $label = $catalog === 'pc' ? 'PC (IIDI)' : 'CV (DCVI)';

        $this->setProgress(30, "Extraction complete for {$label}. Updating database tables (Phase 2/3)...");

        try {
            $cCodesPath = $outputDir.'/ccodes_export.csv';
            if ($catalog === 'cv' && file_exists($cCodesPath)) {
                $cCount = $this->importCCodes($cCodesPath);
                Log::info('Upserted C-codes', ['count' => $cCount]);
            }

            $supersessionsPath = $outputDir.'/supersessions_export.csv';
            $sCount = 0;
            if (file_exists($supersessionsPath)) {
                $deleted = $this->deleteCatalogRows($catalog);
                Log::info('Cleared previous supersession rows for catalog', [
                    'catalog' => $catalog,
                    'deleted' => $deleted,
                ]);
                $sCount = $this->importSupersessions($supersessionsPath, $catalog, $label);
                Log::info('Imported supersessions', ['catalog' => $catalog, 'count' => $sCount]);
            }

            Cache::forget('health:archive_metadata');
            $this->setProgress(100, "{$label} import complete ({$sCount} rows loaded).", 'completed');
        } catch (\Throwable $e) {
            Log::error('Supersessions DB import failed', ['catalog' => $catalog, 'error' => $e->getMessage()]);
            $this->setProgress(0, "Database import failed ({$label}): ".$e->getMessage(), 'failed');
        } finally {
            @unlink($metaPath);
            @unlink($this->filePath);
        }
    }

    /**
     * Scoped delete: NEVER truncate the whole supersessions table so CV and PC coexist safely.
     */
    public function deleteCatalogRows(string $catalog): int
    {
        $driver = DB::getDriverName();
        $totalDeleted = 0;

        $scope = function () use ($catalog) {
            $query = DB::table('supersessions');
            if ($catalog === 'pc') {
                return $query->where('source', self::PC_SOURCE_TAG);
            }

            return $query->where(function ($q) {
                $q->where('source', '!=', self::PC_SOURCE_TAG)
                    ->orWhereNull('source');
            });
        };

        if ($driver === 'mysql') {
            do {
                $deleted = $scope()->limit(20000)->delete();
                $totalDeleted += $deleted;
            } while ($deleted > 0);
        } else {
            $totalDeleted = $scope()->delete();
        }

        return $totalDeleted;
    }

    public function importSupersessionsCsv(string $path, string $catalog = 'cv'): int
    {
        $label = $catalog === 'pc' ? 'PC (IIDI)' : 'CV (DCVI)';

        return $this->importSupersessions($path, $catalog, $label);
    }

    private function setProgress(int $progress, string $message, string $status = 'running'): void
    {
        Cache::put('supersession_import_progress', [
            'progress' => $progress,
            'message' => $message,
            'status' => $status,
            'updated_at' => now()->toIso8601String(),
        ], 3600);
    }

    private function importCCodes(string $path): int
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return 0;
        }

        fgetcsv($handle, 0, ',', '"', '');
        $now = now();
        $chunk = [];
        $count = 0;

        while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $code = isset($data[0]) ? trim((string) $data[0]) : '';
            if ($code === '') {
                continue;
            }

            $chunk[] = [
                'code' => substr($code, 0, 50),
                'description' => $data[1] ?? null,
                'status_description' => $data[2] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $count++;

            if (count($chunk) >= 1000) {
                DB::table('c_codes')->upsert($chunk, ['code'], ['description', 'status_description', 'updated_at']);
                $chunk = [];
            }
        }

        if (! empty($chunk)) {
            DB::table('c_codes')->upsert($chunk, ['code'], ['description', 'status_description', 'updated_at']);
        }

        fclose($handle);
        @unlink($path);

        return $count;
    }

    private function importSupersessions(string $path, string $catalog, string $label): int
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return 0;
        }

        $header = fgetcsv($handle, 0, ',', '"', '');
        if (! is_array($header)) {
            fclose($handle);
            @unlink($path);

            return 0;
        }

        $colMap = array_flip($header);
        $totalLines = max(1, (int) shell_exec('wc -l < '.escapeshellarg($path)));
        $now = now();
        $chunk = [];
        $rowCount = 0;
        $inserted = 0;
        $defaultSource = $catalog === 'pc' ? self::PC_SOURCE_TAG : 'DCVI';

        while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rowCount++;
            $rawFrom = isset($colMap['FromPart']) ? (string) ($data[$colMap['FromPart']] ?? '') : '';
            $rawTo = isset($colMap['ToPart']) ? (string) ($data[$colMap['ToPart']] ?? '') : '';
            $fromPart = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $rawFrom));
            $toPart = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $rawTo));

            if ($fromPart === '' || $toPart === '' || $fromPart === $toPart) {
                continue;
            }

            $rawCode = isset($colMap['Code']) ? trim((string) ($data[$colMap['Code']] ?? '')) : '';
            $sourceVal = isset($colMap['Source']) ? trim((string) ($data[$colMap['Source']] ?? '')) : '';

            $chunk[] = [
                'from_part' => substr($fromPart, 0, 100),
                'to_part' => substr($toPart, 0, 100),
                'code' => $rawCode !== '' ? substr(strtoupper($rawCode), 0, 50) : null,
                'concat' => isset($colMap['Concat']) ? substr((string) ($data[$colMap['Concat']] ?? ''), 0, 255) : null,
                'qty0' => isset($colMap['Qty0']) && $data[$colMap['Qty0']] !== '' ? (int) $data[$colMap['Qty0']] : 1,
                'qty1' => isset($colMap['Qty1']) && $data[$colMap['Qty1']] !== '' ? (int) $data[$colMap['Qty1']] : 1,
                'len' => isset($colMap['Len']) && $data[$colMap['Len']] !== '' ? (int) $data[$colMap['Len']] : strlen($toPart),
                'validity' => isset($colMap['Validity']) ? substr((string) ($data[$colMap['Validity']] ?? ''), 0, 100) : null,
                'source' => substr($sourceVal !== '' ? $sourceVal : $defaultSource, 0, 100),
                'input' => isset($colMap['Input']) ? substr((string) ($data[$colMap['Input']] ?? ''), 0, 100) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $inserted++;

            if (count($chunk) >= 5000) {
                DB::table('supersessions')->insert($chunk);
                $chunk = [];
                $progress = min(99, 30 + (int) (($rowCount / $totalLines) * 70));
                $this->setProgress($progress, "Saving {$label} supersessions: {$inserted} rows...");
            }
        }

        if (! empty($chunk)) {
            DB::table('supersessions')->insert($chunk);
        }

        fclose($handle);
        @unlink($path);

        return $inserted;
    }
}
