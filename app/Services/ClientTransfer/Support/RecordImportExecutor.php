<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

use App\Services\ClientTransfer\Contracts\DatasetInterface;
use App\Services\ClientTransfer\Datasets\BaseDataset;
use App\Services\ClientTransfer\Logging\ImportRun;
use Illuminate\Support\Facades\DB;

/**
 * Imports one NDJSON record with exactly-once semantics (F14, F18, F20).
 *
 * Used by BOTH the queued slice job and the CLI importer so the two paths
 * share idempotency and transaction boundaries.
 */
final class RecordImportExecutor
{
    private readonly TransferLedger $ledger;

    public function __construct(
        private readonly ReferenceMap $refMap,
        private readonly ImportRun $run,
        ?TransferLedger $ledger = null,
    ) {
        $this->ledger = $ledger ?? new TransferLedger($run->runId);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return 'imported'|'skipped'
     */
    public function import(DatasetInterface $dataset, array $record, BlobManager $blobs, string $partFile, int $recordIndex): string
    {
        $ref = self::recordRef($record);
        $connection = $dataset instanceof BaseDataset ? $dataset->businessConnection() : null;
        $ledgerOn = $ref !== '' && $this->ledger->isAvailable($connection);

        if ($ledgerOn) {
            $committedId = $this->ledger->find($connection, $ref);
            if ($committedId !== null) {
                // Committed by an earlier attempt: repair the cache, never insert twice.
                if (! $this->refMap->has($ref) && $committedId > 0) {
                    $this->refMap->set($ref, ReferenceMap::entityTypeOf($ref), $committedId);
                }

                return 'skipped';
            }
            if ($this->refMap->has($ref)) {
                // Cache says imported but the business DB never committed it (rolled back).
                $this->refMap->forget($ref);
            }
        } elseif ($ref !== '' && $this->refMap->hasImported($ref)) {
            return 'skipped'; // Legacy target without ledger table: refmap-only idempotency.
        }

        DB::connection($connection)->transaction(function () use ($dataset, $record, $blobs, $partFile, $recordIndex, $ref, $connection, $ledgerOn): void {
            $dataset->importRecord(
                record: $record,
                refMap: $this->refMap,
                run: $this->run,
                blobs: $blobs,
                partFile: $partFile,
                recordIndex: $recordIndex,
            );

            if ($ledgerOn && $this->refMap->has($ref)) {
                $this->ledger->record($connection, $dataset->key(), $ref, $this->refMap->get($ref));
            }
        });

        return 'imported';
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public static function recordRef(array $record): string
    {
        $ref = (string) ($record['ref'] ?? ($record['_ref'] ?? ''));
        if ($ref !== '') {
            return $ref;
        }
        // Composite rows without their own ref (topic tag assignments).
        if (! empty($record['topic_ref']) && ! empty($record['tag_ref'])) {
            return (string) $record['topic_ref'].'_'.(string) $record['tag_ref']; // matches retry export convention
        }

        return '';
    }

    public function ledger(): TransferLedger
    {
        return $this->ledger;
    }
}
