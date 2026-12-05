<?php

declare(strict_types=1);

namespace App\Jobs\ClientTransfer;

use App\Models\ClientTransferRun;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ValidateSeoImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** F17: explicit limits below queue retry_after (1200s); not retried automatically. */
    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public readonly string $runId)
    {
        $this->onQueue('client-transfer');
    }

    public function handle(): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run === null || $run->shouldStopTransfer()) {
            return;
        }

        $run->update([
            'phase' => 'validate',
        ]);

        $refMap = new ReferenceMap($this->runId);
        $failedCount = $refMap->countByStatus('failed');
        $blockedCount = $refMap->countByStatus('blocked_by_parent');
        $warningsCount = $refMap->countByStatus('warning');
        $missingRefsCount = $refMap->countMissingRefs();

        // Update run metrics from persistent log storage without mixing blocked into failed
        $run->update([
            'failed_count' => $failedCount,
            'blocked_count' => $blockedCount,
            'warnings_count' => $warningsCount,
            'missing_refs_count' => $missingRefsCount,
        ]);

        $stagingDir = storage_path("app/client-transfer/staging_import_{$this->runId}");
        $mediaDataset = (new \App\Services\ClientTransfer\DatasetRegistry)->get('media');
        if ($mediaDataset instanceof \App\Services\ClientTransfer\Datasets\MediaDataset) {
            $mediaDataset->setMediaBinaryManager(new \App\Services\ClientTransfer\Support\MediaBinaryManager($stagingDir));
            $mediaDataset->validateImportedBinaries($refMap, new \App\Services\ClientTransfer\Logging\ImportRun($this->runId, $refMap));
            $failedCount = $refMap->countByStatus('failed');
            $run->update(['failed_count' => $failedCount]);
        }

        $run->refresh();
        if ($run->shouldStopTransfer()) {
            return;
        }

        BuildRetryPackageJob::dispatch($this->runId)->onQueue('client-transfer');
    }

    public function failed(\Throwable $e): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run !== null && ! $run->isCancelled()) {
            $run->markFailed($e->getMessage());
        }
    }
}
