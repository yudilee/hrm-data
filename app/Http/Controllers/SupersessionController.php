<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ImportSupersessionsJob;
use App\Models\CCode;
use App\Models\Supersession;
use App\Services\SupersessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupersessionController extends Controller
{
    public function __construct(protected SupersessionService $service) {}

    public function index()
    {
        return view('supersessions.index', [
            'results' => null,
            'batchResults' => null,
            'query' => '',
            'history' => session()->get('supersession_history', []),
            'stats' => $this->catalogStats(),
            'importProgress' => Cache::get('supersession_import_progress'),
        ]);
    }

    public function search(Request $request)
    {
        $input = trim((string) $request->input('part_number', ''));

        if ($input === '') {
            return redirect()->route('supersessions.index');
        }

        // Batch search (comma, semicolon, newline, or whitespace separated)
        $tokens = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $input) ?: [])));

        if (count($tokens) > 1) {
            return view('supersessions.index', [
                'results' => null,
                'batchResults' => $this->service->batchLookup($tokens),
                'query' => $input,
                'history' => session()->get('supersession_history', []),
                'stats' => $this->catalogStats(),
                'importProgress' => Cache::get('supersession_import_progress'),
            ]);
        }

        $result = $this->service->lookup($tokens[0]);

        $history = session()->get('supersession_history', []);
        $pn = $result['requested_pn'];
        if ($pn !== '') {
            $history = array_values(array_filter($history, fn ($h) => $h !== $pn));
            array_unshift($history, $pn);
            $history = array_slice($history, 0, 6);
            session()->put('supersession_history', $history);
        }

        return view('supersessions.index', [
            'results' => $result,
            'batchResults' => null,
            'query' => $input,
            'history' => $history,
            'stats' => $this->catalogStats(),
            'importProgress' => Cache::get('supersession_import_progress'),
        ]);
    }

    public function autocomplete(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', $request->query('query', ''));

        return response()->json($this->service->autocomplete($q, 10));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $pn = (string) $request->query('part_number', '');
        $result = $this->service->lookup($pn);
        $filename = 'supersession_'.preg_replace('/[^A-Z0-9]/', '', $result['requested_pn'] ?: 'export').'.csv';

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            if (! $out) {
                return;
            }
            fputcsv($out, ['Requested PN', 'Latest PN', 'Relation', 'Part Number', 'C-Code', 'Interchangeability', 'Qty Old', 'Qty New', 'Can Substitute for Stock']);

            foreach ($result['family'] as $member) {
                fputcsv($out, [
                    $result['requested_pn'],
                    $result['latest_pn'],
                    $member['relation'],
                    $member['part'],
                    $member['c_code'] ?? '',
                    $member['interchangeability'],
                    $member['qty0'] ?? '',
                    $member['qty1'] ?? '',
                    $member['can_substitute_for_stock'] ? 'yes' : 'no',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsb,xlsx,xls|max:51200',
        ]);

        $uploadDir = storage_path('app/private/supersessions');
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $file = $request->file('excel_file');
        $filename = 'supersessions_'.now()->format('Ymd_His').'.'.$file->getClientOriginalExtension();
        $dest = $uploadDir.'/'.$filename;
        $file->move($uploadDir, $filename);

        Cache::put('supersession_import_progress', [
            'progress' => 5,
            'message' => 'Upload complete. Queued for extraction...',
            'status' => 'running',
            'updated_at' => now()->toIso8601String(),
        ], 3600);

        ImportSupersessionsJob::dispatch($dest);

        return response()->json([
            'success' => true,
            'message' => 'DCVI Supersede workbook uploaded and queued for import.',
        ]);
    }

    public function progress(): JsonResponse
    {
        $cached = Cache::get('supersession_import_progress');

        if (is_array($cached) && ($cached['status'] ?? '') === 'running') {
            $hasPending = false;
            try {
                $hasPending = DB::table('jobs')->count() > 0;
            } catch (\Throwable) {
            }

            if (! $hasPending && ($cached['progress'] ?? 0) >= 5 && ($cached['progress'] ?? 0) < 100) {
                return response()->json([
                    'progress' => $cached['progress'],
                    'message' => $cached['message'],
                    'status' => 'running',
                ]);
            }
        }

        return response()->json($cached ?? [
            'progress' => 0,
            'message' => 'Ready to upload DCVI XLSB workbook.',
            'status' => 'idle',
        ]);
    }

    /**
     * @return array{supersessions: int, cv_count: int, pc_count: int, c_codes: int}
     */
    private function catalogStats(): array
    {
        try {
            $pcCount = (int) Supersession::where('source', SupersessionService::PC_SOURCE_TAG)->count();
            $total = (int) Supersession::count();

            return [
                'supersessions' => $total,
                'cv_count' => max(0, $total - $pcCount),
                'pc_count' => $pcCount,
                'c_codes' => (int) CCode::count(),
            ];
        } catch (\Throwable) {
            return ['supersessions' => 0, 'cv_count' => 0, 'pc_count' => 0, 'c_codes' => 0];
        }
    }
}
