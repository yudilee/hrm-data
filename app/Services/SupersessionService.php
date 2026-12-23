<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Supersession;

class SupersessionService
{
    public const MAX_HOPS = 15;

    public const MAX_FAMILY_NODES = 50;

    /**
     * Normalize a part number by removing non-alphanumeric characters and uppercasing.
     */
    public function normalize(string $pn): string
    {
        return strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $pn));
    }

    /**
     * Resolve a raw part number against the supersessions table.
     * Tries exact normalized match first, then strips leading Odoo ATPM prefixes
     * ('X' or 'Q') when length > 6 (e.g. XQ2100214 -> Q2100214, QA4001840202 -> A4001840202).
     *
     * @return array{normalized: string, resolved: string, matched_as: string, exists: bool}
     */
    public function resolvePartNumber(string $raw): array
    {
        $normalized = $this->normalize($raw);

        if ($normalized === '') {
            return [
                'normalized' => '',
                'resolved' => '',
                'matched_as' => 'none',
                'exists' => false,
            ];
        }

        if ($this->partExists($normalized)) {
            return [
                'normalized' => $normalized,
                'resolved' => $normalized,
                'matched_as' => 'exact',
                'exists' => true,
            ];
        }

        $candidate = $normalized;
        if (strlen($candidate) > 6 && in_array($candidate[0], ['X', 'Q'], true)) {
            $stripped = substr($candidate, 1);
            if ($this->partExists($stripped)) {
                return [
                    'normalized' => $normalized,
                    'resolved' => $stripped,
                    'matched_as' => 'prefix_normalized',
                    'exists' => true,
                ];
            }
            if (strlen($stripped) > 6 && in_array($stripped[0], ['X', 'Q'], true)) {
                $doubleStripped = substr($stripped, 1);
                if ($this->partExists($doubleStripped)) {
                    return [
                        'normalized' => $normalized,
                        'resolved' => $doubleStripped,
                        'matched_as' => 'prefix_normalized',
                        'exists' => true,
                    ];
                }
            }
        }

        return [
            'normalized' => $normalized,
            'resolved' => $normalized,
            'matched_as' => 'none',
            'exists' => false,
        ];
    }

    /**
     * Full cycle-safe supersession lookup with forward chain, backward BFS
     * predecessors, and unified interchangeable family list for Odoo stock checks.
     */
    public function lookup(string $rawPartNumber): array
    {
        $resolution = $this->resolvePartNumber($rawPartNumber);
        $requestedInput = $resolution['normalized'];
        $partNumber = $resolution['resolved'];

        if (! $resolution['exists']) {
            return [
                'requested_pn' => $requestedInput,
                'resolved_pn' => $partNumber,
                'matched_as' => 'none',
                'found' => false,
                'validity' => 'Part Not Found',
                'latest_pn' => $requestedInput,
                'is_latest' => false,
                'latest_c_code' => null,
                'latest_status_description' => 'The requested part number was not found in the DCVI supersession catalog.',
                'qty0' => null,
                'qty1' => null,
                'predecessor' => null,
                'predecessors' => [],
                'chain' => [[
                    'level' => 0,
                    'part' => $requestedInput,
                    'status' => 'Not Found',
                    'code' => null,
                    'qty0' => null,
                    'qty1' => null,
                    'interchangeability' => 'unknown',
                    'status_description' => null,
                ]],
                'family' => [],
            ];
        }

        $chain = [[
            'level' => 0,
            'part' => $partNumber,
            'status' => 'Requested PN',
            'code' => null,
            'qty0' => null,
            'qty1' => null,
            'interchangeability' => 'unknown',
            'status_description' => null,
        ]];

        // Forward chain traversal with proper cycle detection.
        $currentPart = $partNumber;
        $latestPart = $partNumber;
        $latestCCode = null;
        $latestStatusDescription = null;
        $validity = 'Ready to Use';
        $lastQty0 = null;
        $lastQty1 = null;
        $visited = [$partNumber => true];

        for ($i = 1; $i <= self::MAX_HOPS; $i++) {
            $row = Supersession::with('cCode')
                ->where('from_part', $currentPart)
                ->orderByRaw('CASE WHEN to_part != from_part THEN 0 ELSE 1 END')
                ->orderBy('id')
                ->first();

            if (! $row) {
                break;
            }

            $nextPart = strtoupper(trim((string) $row->to_part));
            $nextCode = $row->code ? trim((string) $row->code) : null;
            $statusDesc = $row->cCode?->status_description ?: $row->cCode?->description;
            $interchangeability = $this->classifyInterchangeability($nextCode, $statusDesc);

            $lastNode = end($chain);
            if ($nextPart === $currentPart && $nextCode === ($lastNode['code'] ?? null)) {
                break;
            }

            if ($nextPart === $currentPart) {
                if ($nextCode) {
                    $latestCCode = $nextCode;
                    $latestStatusDescription = $statusDesc;
                    $validity = $row->validity ?: $validity;
                }
                $chain[0]['status'] = $nextCode ?: $chain[0]['status'];
                $chain[0]['code'] = $nextCode;
                $chain[0]['interchangeability'] = $interchangeability;
                $chain[0]['status_description'] = $statusDesc;
                break;
            }

            if (isset($visited[$nextPart])) {
                break;
            }

            // Record BEFORE advancing $currentPart (fixes legacy cycle bug).
            $visited[$nextPart] = true;
            $currentPart = $nextPart;
            $latestPart = $nextPart;
            $validity = $row->validity ?: $validity;
            $lastQty0 = $row->qty0;
            $lastQty1 = $row->qty1;

            if ($nextCode) {
                $latestCCode = $nextCode;
                $latestStatusDescription = $statusDesc;
            }

            $chain[] = [
                'level' => count($chain),
                'part' => $nextPart,
                'status' => $nextCode ?: 'Replaced',
                'code' => $nextCode,
                'qty0' => $row->qty0,
                'qty1' => $row->qty1,
                'interchangeability' => $interchangeability,
                'status_description' => $statusDesc,
            ];
        }

        // Backward BFS traversal for all predecessors (capped to MAX_HOPS & MAX_FAMILY_NODES).
        $predecessorNodes = $this->collectPredecessors($partNumber);
        $predecessorParts = array_values(array_map(fn ($n) => $n['part'], $predecessorNodes));

        // If requested part is already the latest generation, inherit status from the latest incoming link.
        if (count($chain) === 1 && ! empty($predecessorNodes)) {
            $incoming = Supersession::with('cCode')
                ->where('to_part', $partNumber)
                ->where('from_part', '!=', $partNumber)
                ->whereNotNull('code')
                ->orderByDesc('id')
                ->first();

            if ($incoming) {
                $inDesc = $incoming->cCode?->status_description ?: $incoming->cCode?->description;
                $latestCCode = $incoming->code ? trim((string) $incoming->code) : null;
                $latestStatusDescription = $inDesc;
                $validity = $incoming->validity ?: $validity;
                $lastQty0 = $incoming->qty0;
                $lastQty1 = $incoming->qty1;
                $chain[0]['status'] = $latestCCode ?: 'Latest';
                $chain[0]['code'] = $latestCCode;
                $chain[0]['interchangeability'] = $this->classifyInterchangeability($latestCCode, $inDesc);
                $chain[0]['status_description'] = $inDesc;
            }
        }

        $isLatest = ($partNumber === $latestPart);
        $summaryDescription = $isLatest
            ? 'The requested PN is already the latest generation.'
            : "Replaced by {$latestPart}";

        // Build unified family list (requested + successors + predecessors).
        $family = [];
        $seen = [];

        $family[] = [
            'part' => $partNumber,
            'relation' => 'requested',
            'c_code' => $chain[0]['code'],
            'qty0' => null,
            'qty1' => null,
            'interchangeability' => $chain[0]['interchangeability'],
            'can_substitute_for_stock' => true,
        ];
        $seen[$partNumber] = true;

        foreach (array_slice($chain, 1) as $node) {
            if (isset($seen[$node['part']])) {
                continue;
            }
            $seen[$node['part']] = true;
            $family[] = [
                'part' => $node['part'],
                'relation' => 'successor',
                'c_code' => $node['code'],
                'qty0' => $node['qty0'],
                'qty1' => $node['qty1'],
                'interchangeability' => $node['interchangeability'],
                'can_substitute_for_stock' => $node['interchangeability'] !== 'non_interchangeable',
            ];
        }

        foreach ($predecessorNodes as $pred) {
            if (isset($seen[$pred['part']]) || count($family) >= self::MAX_FAMILY_NODES) {
                continue;
            }
            $seen[$pred['part']] = true;
            $family[] = [
                'part' => $pred['part'],
                'relation' => 'predecessor',
                'c_code' => $pred['code'],
                'qty0' => $pred['qty0'],
                'qty1' => $pred['qty1'],
                'interchangeability' => $pred['interchangeability'],
                'can_substitute_for_stock' => $pred['interchangeability'] === 'two_way',
            ];
        }

        return [
            'requested_pn' => $requestedInput,
            'resolved_pn' => $partNumber,
            'matched_as' => $resolution['matched_as'],
            'found' => true,
            'validity' => $validity,
            'latest_pn' => $latestPart,
            'is_latest' => $isLatest,
            'latest_c_code' => $latestCCode,
            'latest_status_description' => $latestStatusDescription ?: $summaryDescription,
            'summary' => $summaryDescription,
            'qty0' => $lastQty0,
            'qty1' => $lastQty1,
            'predecessor' => $predecessorParts[0] ?? null,
            'predecessors' => $predecessorParts,
            'chain' => $chain,
            'family' => $family,
        ];
    }

    /**
     * Batch lookup for up to 100 part numbers.
     *
     * @param  array<int, string>  $partNumbers
     * @return array<int, array<string, mixed>>
     */
    public function batchLookup(array $partNumbers): array
    {
        $limited = array_slice(array_values(array_filter(array_map('strval', $partNumbers))), 0, 100);
        $results = [];

        foreach ($limited as $pn) {
            $results[] = $this->lookup($pn);
        }

        return $results;
    }

    /**
     * Autocomplete matching part numbers from from_part and to_part.
     *
     * @return array<int, string>
     */
    public function autocomplete(string $query, int $limit = 10): array
    {
        $normalized = $this->normalize($query);
        if (strlen($normalized) < 2) {
            return [];
        }

        return Supersession::where('from_part', 'like', $normalized.'%')
            ->select('from_part')
            ->distinct()
            ->limit($limit)
            ->pluck('from_part')
            ->values()
            ->all();
    }

    private function partExists(string $pn): bool
    {
        return Supersession::where('from_part', $pn)
            ->orWhere('to_part', $pn)
            ->exists();
    }

    /**
     * BFS walk backward through to_part -> from_part edges.
     *
     * @return array<int, array{part: string, depth: int, code: ?string, qty0: ?int, qty1: ?int, interchangeability: string}>
     */
    private function collectPredecessors(string $startPart): array
    {
        $visited = [$startPart => true];
        $queue = [['part' => $startPart, 'depth' => 0]];
        $results = [];

        while (! empty($queue) && count($results) < self::MAX_FAMILY_NODES) {
            $current = array_shift($queue);
            if ($current['depth'] >= self::MAX_HOPS) {
                continue;
            }

            $rows = Supersession::with('cCode')
                ->where('to_part', $current['part'])
                ->where('from_part', '!=', $current['part'])
                ->limit(25)
                ->get();

            foreach ($rows as $row) {
                $from = strtoupper(trim((string) $row->from_part));
                if ($from === '' || isset($visited[$from])) {
                    continue;
                }
                $visited[$from] = true;

                $code = $row->code ? trim((string) $row->code) : null;
                $desc = $row->cCode?->status_description ?: $row->cCode?->description;

                $results[] = [
                    'part' => $from,
                    'depth' => $current['depth'] + 1,
                    'code' => $code,
                    'qty0' => $row->qty0,
                    'qty1' => $row->qty1,
                    'interchangeability' => $this->classifyInterchangeability($code, $desc),
                ];

                $queue[] = ['part' => $from, 'depth' => $current['depth'] + 1];

                if (count($results) >= self::MAX_FAMILY_NODES) {
                    break;
                }
            }
        }

        return $results;
    }

    /**
     * Heuristic classification of DCVI C-code interchangeability semantics.
     */
    private function classifyInterchangeability(?string $code, ?string $description): string
    {
        $c = strtoupper(trim((string) $code));

        // Exact DCVI master C-code mapping (verified against DCVI Supersede Master v1.0).
        if (str_starts_with($c, 'C')) {
            return match ($c) {
                'C21' => 'two_way',
                'C22', 'C23', 'C24', 'C26', 'C27', 'C28', 'C34' => 'one_way_forward',
                'C00' => 'unknown',
                default => 'non_interchangeable',
            };
        }

        $d = strtoupper((string) $description);
        if ($d !== '') {
            if (str_contains($d, 'NOT INTERCHANGE') || str_contains($d, 'NON-INTERCHANGE') || str_contains($d, 'KIT') || str_contains($d, 'NO LONGER')) {
                return 'non_interchangeable';
            }
            if (str_contains($d, 'TWO-WAY') || str_contains($d, 'TWO WAY') || str_contains($d, '2-WAY') || str_contains($d, 'BOTH WAY') || str_contains($d, 'MUTUALLY') || str_contains($d, 'INTERCHANGEABLE IN BOTH')) {
                return 'two_way';
            }
            if (str_contains($d, 'ONE-WAY') || str_contains($d, 'ONE WAY') || str_contains($d, '1-WAY') || str_contains($d, 'SUPERSEDE') || str_contains($d, 'REPLACED BY') || str_contains($d, 'OLD PART CAN BE USED')) {
                return 'one_way_forward';
            }
        }

        if ($c === '') {
            return 'unknown';
        }

        return match (true) {
            str_starts_with($c, '0') || str_starts_with($c, '2') => 'two_way',
            str_starts_with($c, '1') || str_starts_with($c, '3') => 'one_way_forward',
            default => 'unknown',
        };
    }
}
