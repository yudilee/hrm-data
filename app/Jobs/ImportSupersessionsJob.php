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

    public int $timeout = 3600;

    public function __construct(public string $filePath) {}

    public function handle(): void
    {
        $outputDir = storage_path('app/private/supersessions');
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $this->setProgress(5, 'Extracting DCVI XLSB workbook (Phase 1/3)...');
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

        $this->setProgress(30, 'Extraction complete. Loading database tables (Phase 2/3)...');

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        }

        try {
            $cCodesPath = $outputDir.'/ccodes_export.csv';
            if (file_exists($cCodesPath)) {
                DB::table('c_codes')->truncate();
                $cCount = $this->importCCodes($cCodesPath);
                Log::info('Imported C-codes', ['count' => $cCount]);
            }

            $supersessionsPath = $outputDir.'/supersessions_export.csv';
            $sCount = 0;
            if (file_exists($supersessionsPath)) {
                DB::table('supersessions')->truncate();
                $sCount = $this->importSupersessions($supersessionsPath);
                Log::info('Imported supersessions', ['count' => $sCount]);
            }

            Cache::forget('health:archive_metadata');
            $this->setProgress(100, "Import complete ({$sCount} supersession rows loaded).", 'completed');
        } catch (\Throwable $e) {
            Log::error('Supersessions DB import failed', ['error' => $e->getMessage()]);
            $this->setProgress(0, 'Database import failed: '.$e->getMessage(), 'failed');
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            }
            @unlink($this->filePath);
        }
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
                DB::table('c_codes')->insertOrIgnore($chunk);
                $chunk = [];
            }
        }

        if (! empty($chunk)) {
            DB::table('c_codes')->insertOrIgnore($chunk);
        }

        fclose($handle);
        @unlink($path);

        return $count;
    }

    private function importSupersessions(string $path): int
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

        while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rowCount++;
            $fromPart = isset($colMap['FromPart']) ? strtoupper(trim((string) ($data[$colMap['FromPart']] ?? ''))) : '';
            $toPart = isset($colMap['ToPart']) ? strtoupper(trim((string) ($data[$colMap['ToPart']] ?? ''))) : '';

            if ($fromPart === '' || $toPart === '') {
                continue;
            }

            $chunk[] = [
                'from_part' => substr($fromPart, 0, 100),
                'to_part' => substr($toPart, 0, 100),
                'code' => isset($colMap['Code']) ? ($data[$colMap['Code']] !== '' ? substr((string) $data[$colMap['Code']], 0, 50) : null) : null,
                'concat' => isset($colMap['Concat']) ? substr((string) ($data[$colMap['Concat']] ?? ''), 0, 255) : null,
                'qty0' => isset($colMap['Qty0']) ? (int) ($data[$colMap['Qty0']] ?? 0) : null,
                'qty1' => isset($colMap['Qty1']) ? (int) ($data[$colMap['Qty1']] ?? 0) : null,
                'len' => isset($colMap['Len']) ? (int) ($data[$colMap['Len']] ?? 0) : null,
                'validity' => isset($colMap['Validity']) ? substr((string) ($data[$colMap['Validity']] ?? ''), 0, 100) : null,
                'source' => isset($colMap['Source']) ? substr((string) ($data[$colMap['Source']] ?? ''), 0, 100) : null,
                'input' => isset($colMap['Input']) ? substr((string) ($data[$colMap['Input']] ?? ''), 0, 100) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $inserted++;

            if (count($chunk) >= 5000) {
                DB::table('supersessions')->insert($chunk);
                $chunk = [];
                $progress = min(99, 30 + (int) (($rowCount / $totalLines) * 70));
                $this->setProgress($progress, "Saving supersessions: {$inserted} rows...");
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
