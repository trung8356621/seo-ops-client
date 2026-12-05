<?php

declare(strict_types=1);

namespace App\Jobs\ClientTransfer;

use App\Models\ClientTransferRun;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\DeferredReferenceApplier;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ResolveDeferredSliceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(
        public readonly string $runId,
        public readonly int $afterId = 0,
    ) {
        $this->onQueue('client-transfer');
    }

    public function handle(): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run === null || $run->shouldStopTransfer()) {
            return;
        }

        $run->update(['phase' => 'resolve_deferred']);

        $refMap = new ReferenceMap($this->runId);
        $importRun = new ImportRun($this->runId, $refMap);
        $applier = new DeferredReferenceApplier;

        $chunk = $refMap->getDeferredReferencesChunk($this->afterId, limit: 500);
        $lastId = $this->afterId;
        foreach ($chunk as $item) {
            $lastId = (int) $item['id'];
            // Idempotent: re-applying the same resolved id on retry is harmless.
            $applier->resolve($item, $refMap, $importRun);
        }

        $stats = $importRun->getDatasetStats();
        $run->update([
            'warnings_count' => $run->warnings_count + array_sum(array_column($stats, 'warnings')),
            'missing_refs_count' => $run->missing_refs_count + array_sum(array_column($stats, 'missing_refs')),
        ]);

        $run->refresh();
        if ($run->shouldStopTransfer()) {
            return;
        }

        if (count($chunk) === 500) {
            self::dispatch($this->runId, $lastId)->onQueue('client-transfer');

            return;
        }

        // Next phase: internal references inside article content/meta (P0-3/P0-4).
        RemapArticleReferencesSliceJob::dispatch($this->runId, 0)->onQueue('client-transfer');
    }

    public function failed(\Throwable $e): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run !== null && ! $run->isCancelled()) {
            $run->markFailed($e->getMessage());
        }
    }
}
