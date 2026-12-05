<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business-database ledger of imported source refs (F14, F18).
 *
 * The SQLite refmap is a fast cache; the ledger is the source of truth for
 * "was this source record already committed?". Each record import runs inside
 * one business transaction that also writes the ledger row, so:
 *   - worker dies before commit  → business rows AND ledger row roll back;
 *     a stale refmap entry is detected (no ledger) and the record is re-imported;
 *   - worker dies after commit   → ledger row exists; retry skips the record and
 *     repairs the refmap from the ledger.
 */
final class TransferLedger
{
    public const TABLE = 'client_transfer_ledger';

    /** @var array<string, bool> */
    private static array $available = [];

    public function __construct(private readonly string $runId) {}

    public function isAvailable(?string $connection): bool
    {
        $key = $connection ?? '__default__';
        if (! array_key_exists($key, self::$available)) {
            try {
                self::$available[$key] = Schema::connection($connection)->hasTable(self::TABLE);
            } catch (\Throwable) {
                self::$available[$key] = false;
            }
        }

        return self::$available[$key];
    }

    public static function forgetAvailability(): void
    {
        self::$available = [];
    }

    public function find(?string $connection, string $sourceRef): ?int
    {
        if ($sourceRef === '' || ! $this->isAvailable($connection)) {
            return null;
        }
        $row = $this->db($connection)->table(self::TABLE)
            ->where('run_id', $this->runId)
            ->where('source_ref', $sourceRef)
            ->first(['target_id']);

        return $row === null ? null : (int) ($row->target_id ?? 0);
    }

    public function has(?string $connection, string $sourceRef): bool
    {
        if ($sourceRef === '' || ! $this->isAvailable($connection)) {
            return false;
        }

        return $this->db($connection)->table(self::TABLE)
            ->where('run_id', $this->runId)
            ->where('source_ref', $sourceRef)
            ->exists();
    }

    public function record(?string $connection, string $dataset, string $sourceRef, ?int $targetId): void
    {
        if ($sourceRef === '' || ! $this->isAvailable($connection)) {
            return;
        }
        $this->db($connection)->table(self::TABLE)->insert([
            'run_id' => $this->runId,
            'dataset' => $dataset,
            'source_ref' => $sourceRef,
            'target_id' => $targetId,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, int> dataset => committed records
     */
    public function countsByDataset(?string $connection): array
    {
        if (! $this->isAvailable($connection)) {
            return [];
        }

        return $this->db($connection)->table(self::TABLE)
            ->where('run_id', $this->runId)
            ->selectRaw('dataset, COUNT(*) AS aggregate')
            ->groupBy('dataset')
            ->pluck('aggregate', 'dataset')
            ->map(static fn ($v): int => (int) $v)
            ->all();
    }

    public function purgeRun(?string $connection): int
    {
        if (! $this->isAvailable($connection)) {
            return 0;
        }

        return $this->db($connection)->table(self::TABLE)->where('run_id', $this->runId)->delete();
    }

    private function db(?string $connection): ConnectionInterface
    {
        return DB::connection($connection);
    }
}
