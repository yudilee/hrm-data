<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CustomerNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CleanPlaceholderLinksCommand extends Command
{
    protected $signature = 'rts:clean-placeholder-links
                            {--apply : Apply the cleanup (default is a dry-run preview)}';

    protected $description = 'Remove placeholder walk-in CCUST codes from customer legacy_mappings and unlink them from service histories';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $normalizer = app(CustomerNormalizer::class);

        $this->info($apply
            ? 'APPLY MODE — placeholder links will be cleared.'
            : 'DRY-RUN MODE — no changes will be written. Use --apply to execute.');

        // Collect the exact CCUST values present in history so the UPDATE uses
        // the same raw values (including any whitespace) that are stored in DB.
        $rawCodes = DB::table('service_histories')
            ->whereNotNull('CCUST')
            ->where('CCUST', '!=', '')
            ->distinct()
            ->pluck('CCUST')
            ->filter(fn ($code) => $normalizer->isPlaceholderCcust((string) $code))
            ->unique()
            ->values();

        $displayCodes = $rawCodes
            ->map(fn ($code) => trim((string) $code))
            ->unique()
            ->values();

        $historiesMatched = 0;
        $historiesLinked = 0;

        if ($rawCodes->isNotEmpty()) {
            $historiesMatched = DB::table('service_histories')
                ->whereIn('CCUST', $rawCodes->all())
                ->count();

            $historiesLinked = DB::table('service_histories')
                ->whereIn('CCUST', $rawCodes->all())
                ->whereNotNull('customer_id')
                ->count();
        }

        $customersChanged = 0;
        $mappingsRemoved = 0;
        $changedCustomerIds = [];
        $now = now();

        // Use the query builder (no Eloquent hydration) and batch updates per
        // 500-row chunk; 26k+ customers carry placeholder mappings in live data.
        DB::table('master_customers')
            ->select('id', 'legacy_mappings')
            ->whereNotNull('legacy_mappings')
            ->orderBy('id')
            ->chunkById(500, function ($customers) use (
                $normalizer,
                $apply,
                $now,
                &$customersChanged,
                &$mappingsRemoved,
                &$changedCustomerIds
            ) {
                $updates = [];

                foreach ($customers as $customer) {
                    $mappings = json_decode((string) $customer->legacy_mappings, true);
                    if (! is_array($mappings)) {
                        $mappings = [];
                    }

                    $kept = [];
                    $removedHere = 0;

                    foreach ($mappings as $mapping) {
                        $magic = is_array($mapping) ? ($mapping['magic'] ?? null) : null;

                        if ($magic !== null && $normalizer->isPlaceholderCcust((string) $magic)) {
                            $removedHere++;

                            continue;
                        }

                        $kept[] = $mapping;
                    }

                    if ($removedHere === 0) {
                        continue;
                    }

                    $customersChanged++;
                    $mappingsRemoved += $removedHere;

                    if (count($changedCustomerIds) < 20) {
                        $changedCustomerIds[] = $customer->id;
                    }

                    if ($apply) {
                        $kept = array_values($kept);
                        $branches = [];
                        foreach ($kept as $mapping) {
                            if (is_array($mapping) && ! empty($mapping['branch'])) {
                                $branches[(string) $mapping['branch']] = true;
                            }
                        }
                        ksort($branches);

                        $updates[$customer->id] = [
                            'legacy_mappings' => json_encode($kept),
                            'sources' => json_encode(array_keys($branches)),
                            'updated_at' => $now,
                        ];
                    }
                }

                if ($apply && $updates !== []) {
                    DB::transaction(function () use ($updates) {
                        foreach ($updates as $id => $data) {
                            DB::table('master_customers')->where('id', $id)->update($data);
                        }
                    });
                }
            });

        $historiesUnlinked = 0;

        if ($apply && $historiesLinked > 0) {
            // Keep each transaction small (~5,000 rows) so LIVE viewer/API
            // reads are not blocked by one long-running UPDATE on 169k rows.
            DB::table('service_histories')
                ->select('id')
                ->whereIn('CCUST', $rawCodes->all())
                ->whereNotNull('customer_id')
                ->orderBy('id')
                ->chunkById(5000, function ($rows) use (&$historiesUnlinked, $now) {
                    $ids = $rows->pluck('id')->all();

                    if ($ids === []) {
                        return;
                    }

                    $historiesUnlinked += DB::transaction(function () use ($ids, $now) {
                        return DB::table('service_histories')
                            ->whereIn('id', $ids)
                            ->whereNotNull('customer_id')
                            ->update([
                                'customer_id' => null,
                                'updated_at' => $now,
                            ]);
                    });
                });
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Mode', $apply ? 'APPLY' : 'DRY-RUN'],
                ['Placeholder CCUST codes found', $displayCodes->count()],
                ['Histories with placeholder CCUST', $historiesMatched],
                [$apply ? 'Histories unlinked' : 'Histories that would be unlinked', $apply ? $historiesUnlinked : $historiesLinked],
                [$apply ? 'Customers updated' : 'Customers that would be updated', $customersChanged],
                ['Legacy mapping entries removed', $mappingsRemoved],
            ]
        );

        if ($displayCodes->isNotEmpty()) {
            $sample = $displayCodes->take(15)->implode(', ');
            $suffix = $displayCodes->count() > 15 ? ' ...' : '';
            $this->line("Placeholder codes: {$sample}{$suffix}");
        }

        if ($customersChanged > 0) {
            $this->line('Sample customer IDs: '.implode(', ', $changedCustomerIds));
        }

        if ($apply) {
            Log::info('Placeholder customer links cleaned', [
                'placeholder_codes' => $displayCodes->count(),
                'histories_unlinked' => $historiesLinked,
                'customers_updated' => $customersChanged,
                'legacy_mappings_removed' => $mappingsRemoved,
            ]);
            $this->info('Cleanup applied.');
        } else {
            $this->info('Dry-run only. Re-run with --apply after a verified backup to write changes.');
        }

        return Command::SUCCESS;
    }
}
