<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use Illuminate\Support\Facades\Cache;

/**
 * Product-neutral retrieval ledger (Native Manager V0.4, Plan V2 coverage).
 *
 * MCP reads go from the agent runtime straight to this server, so the Desktop cannot see which records were
 * delivered. A client that sends `X-Native-Ledger: <key>` on its MCP requests gets every delivered record ref
 * recorded here, per (connection, key, ref type). The same connection reads the ledger back through its
 * business workflow provider. Only refs and continuation hints are stored — never record contents.
 */
final class ExternalAgentReadLedger
{
    public const TTL_SECONDS = 21600;

    private const MAX_REFS_PER_TYPE = 20000;

    public static function validKey(mixed $key): ?string
    {
        $key = is_string($key) ? trim($key) : '';

        return preg_match('/^[A-Za-z0-9_.:-]{8,120}$/', $key) === 1 ? $key : null;
    }

    /**
     * @param  list<string>  $refs  e.g. keyword:12
     * @param  array<string, mixed>|null  $next  continuation hint for this population (resource + page/offset)
     */
    public function record(int $connectionId, string $key, int $siteId, string $type, array $refs, ?string $population = null, ?array $next = null, ?int $total = null, string $source = 'mcp'): void
    {
        if (self::validKey($key) === null || ! preg_match('/^[a-z_]{2,40}$/', $type)) {
            return;
        }
        $cacheKey = $this->cacheKey($connectionId, $key);
        Cache::lock($cacheKey.':lock', 10)->block(5, function () use ($cacheKey, $siteId, $type, $refs, $population, $next, $total, $source): void {
            $state = Cache::get($cacheKey);
            $state = is_array($state) ? $state : ['site_id' => $siteId, 'types' => [], 'reads' => 0];
            if ((int) ($state['site_id'] ?? 0) !== $siteId) {
                // A conversation is pinned to one website; a read for another website starts a new ledger.
                $state = ['site_id' => $siteId, 'types' => [], 'reads' => 0];
            }
            $bucket = $state['types'][$type] ?? ['refs' => [], 'sources' => [], 'next' => null, 'total' => null, 'population' => null];
            $known = array_flip($bucket['refs']);
            foreach ($refs as $ref) {
                if (is_string($ref) && str_starts_with($ref, $type.':') && ! isset($known[$ref]) && count($bucket['refs']) < self::MAX_REFS_PER_TYPE) {
                    $bucket['refs'][] = $ref;
                    $known[$ref] = true;
                }
            }
            $bucket['sources'][$source] = ($bucket['sources'][$source] ?? 0) + 1;
            if ($population !== null) {
                $bucket['population'] = $population;
                $bucket['next'] = $next;
                if ($total !== null) {
                    $bucket['total'] = $total;
                }
            }
            $state['types'][$type] = $bucket;
            $state['reads'] = (int) ($state['reads'] ?? 0) + 1;
            $state['updated_at'] = now()->toIso8601String();
            Cache::put($cacheKey, $state, self::TTL_SECONDS);
        });
    }

    /** @return array{site_id: int|null, reads: int, updated_at: string|null, types: array<string, array<string, mixed>>} */
    public function read(int $connectionId, string $key): array
    {
        $state = self::validKey($key) !== null ? Cache::get($this->cacheKey($connectionId, $key)) : null;
        $state = is_array($state) ? $state : [];

        return [
            'site_id' => isset($state['site_id']) ? (int) $state['site_id'] : null,
            'reads' => (int) ($state['reads'] ?? 0),
            'updated_at' => $state['updated_at'] ?? null,
            'types' => is_array($state['types'] ?? null) ? $state['types'] : [],
        ];
    }

    public function forget(int $connectionId, string $key): void
    {
        if (self::validKey($key) !== null) {
            Cache::forget($this->cacheKey($connectionId, $key));
        }
    }

    private function cacheKey(int $connectionId, string $key): string
    {
        return 'ea_read_ledger:'.$connectionId.':'.hash('sha256', $key);
    }
}
