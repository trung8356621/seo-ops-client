<?php

declare(strict_types=1);

namespace App\Jobs\ClientTransfer;

use App\Models\ClientTransferRun;
use App\Services\ClientTransfer\DatasetRegistry;
use App\Services\ClientTransfer\Manifest\DatasetManifest;
use App\Services\ClientTransfer\Manifest\PartManifest;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\NdjsonPartWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ExportDatasetSliceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** F17: below queue retry_after (1200s) so a slow slice is never double-reserved. */
    public int $timeout = 900;

    /** F23: slices are idempotent (see sliceKey()), so a crashed slice may be retried. */
    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $runId,
        public readonly string $datasetKey,
        public readonly int $datasetQueueIndex,
        public readonly int $afterId = 0,
        public readonly int $partIndex = 1,
    ) {
        $this->onQueue('client-transfer');
    }

    public function handle(DatasetRegistry $registry): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->firstOrFail();
        $dataset = $registry->get($this->datasetKey);
        if ($dataset === null) {
            $this->advanceToNextDataset($run);

            return;
        }

        $stagingDir = storage_path("app/client-transfer/staging_export_{$this->runId}");
        $blobDir = $stagingDir.DIRECTORY_SEPARATOR.'content'.DIRECTORY_SEPARATOR.'blobs';
        $blobs = new BlobManager($blobDir);

        $datasetDir = $stagingDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $dataset->relativeSubdir());
        $writer = new NdjsonPartWriter(
            directory: $datasetDir,
            relativeSubdir: $dataset->relativeSubdir(),
            maxRecords: $dataset->maxRecordsPerPart(),
            maxBytes: $dataset->maxBytesPerPart(),
            startPartIndex: $this->partIndex,
        );

        $stateFile = $stagingDir.DIRECTORY_SEPARATOR.'export_state.json';
        $lockFile = $stagingDir.DIRECTORY_SEPARATOR.'export_state.lock';
        $sliceKey = $this->sliceKey();

        // Phase 1 (locked): write the slice once, record its result in the state file.
        $next = self::withStateLock($lockFile, function () use ($stateFile, $sliceKey, $dataset, $writer, $blobs, $run): ?array {
            $state = self::readState($stateFile);
            $done = $state['slices'][$sliceKey] ?? null;
            if (is_array($done) && ! empty($done['dispatched'])) {
                return null; // duplicate delivery of a finished slice
            }

            if (is_array($done)) {
                // Written by an earlier attempt that died before dispatching: reuse, never re-append.
                return ['has_more' => (bool) $done['has_more'], 'last_id' => (int) $done['last_id'], 'parts' => (int) $done['parts']];
            }

            if (array_key_exists($this->datasetKey, (array) ($state['watermarks'] ?? [])) && method_exists($dataset, 'setExportWatermark')) {
                $wm = $state['watermarks'][$this->datasetKey];
                $dataset->setExportWatermark($wm === null ? null : (int) $wm);
            }
            // Same partIndex → same part file names opened with 'wb': a retry overwrites, never appends.
            $slice = $dataset->exportSlice($writer, $blobs, $this->afterId, $dataset->sliceLimit());
            $newParts = $writer->finish();

            $existingParts = (array) ($state['parts'][$this->datasetKey] ?? []);
            $state['parts'][$this->datasetKey] = array_merge($existingParts, array_map(static fn (PartManifest $p): array => $p->toArray(), $newParts));
            $state['counts'][$this->datasetKey] = (int) ($state['counts'][$this->datasetKey] ?? 0) + $slice['count'];
            $state['slices'][$sliceKey] = [
                'count' => (int) $slice['count'],
                'last_id' => (int) $slice['last_id'],
                'has_more' => (bool) $slice['has_more'],
                'parts' => count($newParts),
                'dispatched' => false,
            ];
            if (! $slice['has_more']) {
                // Dataset finished: save its manifest in the state file.
                $datasetManifest = new DatasetManifest(
                    key: $this->datasetKey,
                    count: (int) $state['counts'][$this->datasetKey],
                    dependsOn: $dataset->dependencies(),
                    parts: array_map(static fn (array $arr): PartManifest => PartManifest::fromArray($arr), (array) $state['parts'][$this->datasetKey]),
                );
                $state['dataset_manifests'][$this->datasetKey] = $datasetManifest->toArray();
            }
            self::writeState($stateFile, $state);

            $run->update([
                'phase' => "export:{$this->datasetKey}",
                'current_dataset' => $this->datasetKey,
                'record_offset' => $slice['last_id'],
                'processed_records' => $run->processed_records + $slice['count'],
            ]);

            return ['has_more' => (bool) $slice['has_more'], 'last_id' => (int) $slice['last_id'], 'parts' => count($newParts)];
        });

        if ($next === null) {
            return;
        }

        // Phase 2 (unlocked): dispatch. With a sync queue the next job runs right here,
        // so the lock must not be held (Windows locks are per handle → self-deadlock).
        if ($next['has_more']) {
            ExportDatasetSliceJob::dispatch(
                runId: $this->runId,
                datasetKey: $this->datasetKey,
                datasetQueueIndex: $this->datasetQueueIndex,
                afterId: $next['last_id'],
                partIndex: $this->partIndex + $next['parts'],
            )->onQueue('client-transfer');
        } else {
            $this->advanceToNextDataset($run);
        }

        // Phase 3 (locked, fresh read): mark dispatched without clobbering later slices' state.
        // Staging already removed means the chain finished (finalize ran): nothing to mark.
        if (! is_dir($stagingDir)) {
            return;
        }
        self::withStateLock($lockFile, function () use ($stateFile, $sliceKey): void {
            $state = self::readState($stateFile);
            if (isset($state['slices'][$sliceKey])) {
                $state['slices'][$sliceKey]['dispatched'] = true;
                self::writeState($stateFile, $state);
            }
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private static function withStateLock(string $lockFile, \Closure $callback): mixed
    {
        $lock = fopen($lockFile, 'cb');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock export state.');
        }

        try {
            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function sliceKey(): string
    {
        return $this->datasetKey.':'.$this->afterId.':'.$this->partIndex;
    }

    /**
     * @return array<string, mixed>
     */
    private static function readState(string $stateFile): array
    {
        $state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : [];

        return is_array($state) ? $state : [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function writeState(string $stateFile, array $state): void
    {
        $tmp = $stateFile.'.tmp';
        if (file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false || ! rename($tmp, $stateFile)) {
            throw new \RuntimeException('Cannot persist export state.');
        }
    }

    private function advanceToNextDataset(ClientTransferRun $run): void
    {
        $queue = (array) ($run->metadata['datasets_queue'] ?? []);
        $nextIndex = $this->datasetQueueIndex + 1;

        if (isset($queue[$nextIndex])) {
            ExportDatasetSliceJob::dispatch(
                runId: $this->runId,
                datasetKey: (string) $queue[$nextIndex],
                datasetQueueIndex: $nextIndex,
                afterId: 0,
                partIndex: 1,
            )->onQueue('client-transfer');
        } else {
            FinalizeSeoExportJob::dispatch($this->runId)->onQueue('client-transfer');
        }
    }

    public function failed(\Throwable $e): void
    {
        ClientTransferRun::query()->where('run_id', $this->runId)->first()?->markFailed($e->getMessage());
    }
}
