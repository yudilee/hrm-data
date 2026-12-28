<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class ImportSupersessionsJob implements ShouldQueue
{
    use Queueable;

    public const PC_SOURCE_TAG = 'IIDI_PC';

    private const STAGING_TABLE = 'supersessions_staging';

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

        $this->setProgress(30, "Extraction complete for {$label}. Staging database load (Phase 2/3)...");

        try {
            $cCodesPath = $outputDir.'/ccodes_export.csv';
            if ($catalog === 'cv' && file_exists($cCodesPath)) {
                $cCount = $this->importCCodes($cCodesPath);
                Log::info('Upserted C-codes', ['count' => $cCount]);
            }

            $supersessionsPath = $outputDir.'/supersessions_export.csv';
            $sCount = 0;
            if (file_exists($supersessionsPath)) {
                $sCount = $this->replaceCatalogFromCsv($supersessionsPath, $catalog, $label);
                Log::info('Atomically replaced supersessions catalog', ['catalog' => $catalog, 'count' => $sCount]);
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
     * Atomically stage and swap a catalog's rows from CSV.
     * Existing rows for both CV and PC remain untouched if parsing fails or yields 0 valid rows.
     */
    public function replaceCatalogFromCsv(string $path, string $catalog = 'cv', ?string $label = null): int
    {
        $label = $label ?? ($catalog === 'pc' ? 'PC (IIDI)' : 'CV (DCVI)');
        $handle = @fopen($path, 'r');
        if (! $handle) {
            throw new RuntimeException("Cannot open supersessions CSV: {$path}");
        }

        $header = fgetcsv($handle, 0, ',', '"', '');
        if (! is_array($header)) {
            fclose($handle);
            @unlink($path);
            throw new RuntimeException('Supersessions CSV is empty or missing header row.');
        }

        $colMap = array_flip($header);
        if (! isset($colMap['FromPart']) || ! isset($colMap['ToPart'])) {
            fclose($handle);
            @unlink($path);
            throw new RuntimeException('Supersessions CSV missing required FromPart/ToPart columns.');
        }

        $driver = DB::getDriverName();
        $totalLines = max(1, (int) shell_exec('wc -l < '.escapeshellarg($path)));
        $now = now();
        $defaultSource = $catalog === 'pc' ? self::PC_SOURCE_TAG : 'DCVI';

        if ($driver === 'mysql') {
            DB::statement('DROP TABLE IF EXISTS `'.self::STAGING_TABLE.'`');
            DB::statement('CREATE TABLE `'.self::STAGING_TABLE.'` LIKE `supersessions`');

            $inserted = 0;
            $rowCount = 0;
            $chunk = [];

            try {
                while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    $rowCount++;
                    $mapped = $this->mapCsvRow($data, $colMap, $defaultSource, $now);
                    if ($mapped === null) {
                        continue;
                    }
                    $chunk[] = $mapped;
                    $inserted++;

                    if (count($chunk) >= 5000) {
                        DB::table(self::STAGING_TABLE)->insert($chunk);
                        $chunk = [];
                        $progress = min(90, 30 + (int) (($rowCount / $totalLines) * 60));
                        $this->setProgress($progress, "Staging {$label} supersessions: {$inserted} rows...");
                    }
                }

                if (! empty($chunk)) {
                    DB::table(self::STAGING_TABLE)->insert($chunk);
                }

                if ($inserted === 0) {
                    throw new RuntimeException('No valid rows found in CSV — aborting without modifying live supersessions.');
                }

                $this->setProgress(95, "Swapping {$label} catalog atomically ({$inserted} rows)...");

                DB::transaction(function () use ($catalog): void {
                    $this->scopeCatalog($catalog)->delete();
                    DB::statement(
                        'INSERT INTO `supersessions` '
                        .'(from_part, to_part, code, concat, qty0, qty1, len, validity, source, input, created_at, updated_at) '
                        .'SELECT from_part, to_part, code, concat, qty0, qty1, len, validity, source, input, created_at, updated_at '
                        .'FROM `'.self::STAGING_TABLE.'`'
                    );
                });

                return $inserted;
            } finally {
                fclose($handle);
                @unlink($path);
                DB::statement('DROP TABLE IF EXISTS `'.self::STAGING_TABLE.'`');
            }
        }

        // Non-MySQL drivers (e.g. SQLite in tests): validate all rows before entering transaction.
        $rows = [];
        try {
            while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $mapped = $this->mapCsvRow($data, $colMap, $defaultSource, $now);
                if ($mapped !== null) {
                    $rows[] = $mapped;
                }
            }
        } finally {
            fclose($handle);
            @unlink($path);
        }

        if (empty($rows)) {
            throw new RuntimeException('No valid rows found in CSV — aborting without modifying live supersessions.');
        }

        DB::transaction(function () use ($catalog, $rows): void {
            $this->deleteCatalogRows($catalog);
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('supersessions')->insert($chunk);
            }
        });

        return count($rows);
    }

    /**
     * Scoped delete: NEVER truncate the whole supersessions table so CV and PC coexist safely.
     */
    public function deleteCatalogRows(string $catalog): int
    {
        $driver = DB::getDriverName();
        $totalDeleted = 0;

        if ($driver === 'mysql') {
            do {
                $deleted = $this->scopeCatalog($catalog)->limit(20000)->delete();
                $totalDeleted += $deleted;
            } while ($deleted > 0);
        } else {
            $totalDeleted = $this->scopeCatalog($catalog)->delete();
        }

        return $totalDeleted;
    }

    public function importSupersessionsCsv(string $path, string $catalog = 'cv'): int
    {
        return $this->replaceCatalogFromCsv($path, $catalog);
    }

    private function scopeCatalog(string $catalog)
    {
        $query = DB::table('supersessions');
        if ($catalog === 'pc') {
            return $query->where('source', self::PC_SOURCE_TAG);
        }

        return $query->where(function ($q) {
            $q->where('source', '!=', self::PC_SOURCE_TAG)
                ->orWhereNull('source');
        });
    }

    /**
     * @param  array<int, string|null>  $data
     * @param  array<string, int>  $colMap
     * @return array<string, mixed>|null
     */
    private function mapCsvRow(array $data, array $colMap, string $defaultSource, mixed $now): ?array
    {
        $rawFrom = (string) ($data[$colMap['FromPart']] ?? '');
        $rawTo = (string) ($data[$colMap['ToPart']] ?? '');
        $fromPart = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $rawFrom));
        $toPart = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $rawTo));

        if ($fromPart === '' || $toPart === '' || $fromPart === $toPart) {
            return null;
        }

        $rawCode = isset($colMap['Code']) ? trim((string) ($data[$colMap['Code']] ?? '')) : '';
        $sourceVal = isset($colMap['Source']) ? trim((string) ($data[$colMap['Source']] ?? '')) : '';

        return [
            'from_part' => substr($fromPart, 0, 100),
            'to_part' => substr($toPart, 0, 100),
            'code' => $rawCode !== '' ? substr(strtoupper($rawCode), 0, 50) : null,
            'concat' => isset($colMap['Concat']) ? substr((string) ($data[$colMap['Concat']] ?? ''), 0, 255) : null,
            'qty0' => isset($colMap['Qty0']) && ($data[$colMap['Qty0']] ?? '') !== '' ? (int) $data[$colMap['Qty0']] : 1,
            'qty1' => isset($colMap['Qty1']) && ($data[$colMap['Qty1']] ?? '') !== '' ? (int) $data[$colMap['Qty1']] : 1,
            'len' => isset($colMap['Len']) && ($data[$colMap['Len']] ?? '') !== '' ? (int) $data[$colMap['Len']] : strlen($toPart),
            'validity' => isset($colMap['Validity']) ? substr((string) ($data[$colMap['Validity']] ?? ''), 0, 100) : null,
            'source' => substr($sourceVal !== '' ? $sourceVal : $defaultSource, 0, 100),
            'input' => isset($colMap['Input']) ? substr((string) ($data[$colMap['Input']] ?? ''), 0, 100) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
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
}
