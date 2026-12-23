<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CustomerNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditSharedCcustCommand extends Command
{
    protected $signature = 'rts:audit-shared-ccust {--limit=25 : Maximum number of codes to display}';

    protected $description = 'Read-only audit of non-placeholder CCUST codes attached to many different customer names (business review)';

    public function handle(): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 200);
        $normalizer = app(CustomerNormalizer::class);

        $all = DB::table('service_histories')
            ->select(
                'CCUST',
                DB::raw('COUNT(*) as history_count'),
                DB::raw('COUNT(DISTINCT ENAME) as name_count'),
                DB::raw('COUNT(DISTINCT customer_id) as customer_count')
            )
            ->whereNotNull('CCUST')
            ->where('CCUST', '!=', '')
            ->groupBy('CCUST')
            ->havingRaw('COUNT(DISTINCT ENAME) > 1')
            ->orderByDesc('name_count')
            ->get();

        $excludedPlaceholders = 0;
        $rows = [];

        foreach ($all as $row) {
            if ($normalizer->isPlaceholderCcust((string) $row->CCUST)) {
                $excludedPlaceholders++;

                continue;
            }

            if (count($rows) >= $limit) {
                break;
            }

            $rows[] = [
                $row->CCUST,
                (int) $row->history_count,
                (int) $row->name_count,
                (int) $row->customer_count,
                'Review with branch — multiple names share this CCUST',
            ];
        }

        $this->warn('READ-ONLY AUDIT — no data will be changed.');

        if ($rows === []) {
            $this->info("No non-placeholder CCUST codes shared by multiple ENAMEs found. (Placeholder codes excluded: {$excludedPlaceholders})");

            return Command::SUCCESS;
        }

        $this->table(
            ['CCUST', 'Histories', 'Distinct ENAME', 'Distinct customer_id', 'Action'],
            $rows
        );

        $this->line("Placeholder codes excluded from this list: {$excludedPlaceholders}. Do not auto-delete these shared codes without branch confirmation.");

        return Command::SUCCESS;
    }
}
