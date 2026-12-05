<?php

declare(strict_types=1);

namespace App\Jobs\ClientTransfer;

use App\Models\ClientTransferRun;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\ArticleReferenceRemapPhase;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Rewrites SeoMedia/task/article ids embedded in imported article HTML, editor JSON and
 * article_meta once every dataset (media included) has its target ids (P0-3, P0-4).
 * Re-running a slice is idempotent: each article's rewrite commits together with a
 * ledger marker, and marked articles are skipped.
 */
final class RemapArticleReferencesSliceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(
        public readonly string $runId,
        public readonly int $beforeJournalId = 0,
    ) {
        $this->onQueue('client-transfer');
    }

    public function handle(): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run === null || $run->shouldStopTransfer()) {
            return;
        }

        $run->update(['phase' => 'remap_article_references']);

        $refMap = new ReferenceMap($this->runId);
        $importRun = new ImportRun($this->runId, $refMap);
        $result = (new ArticleReferenceRemapPhase($refMap))->runChunk($importRun, $this->beforeJournalId, 200);

        $metadata = (array) ($run->metadata ?? []);
        $acc = (array) ($metadata['reference_remap'] ?? []);
        foreach (['articles', 'changed_articles', 'changed_meta', 'remapped', 'unresolved', 'paths'] as $k) {
            $acc[$k] = (int) ($acc[$k] ?? 0) + (int) $result[$k];
        }
        $metadata['reference_remap'] = $acc;
        $stats = $importRun->getDatasetStats();
        $run->update([
            'metadata' => $metadata,
            'warnings_count' => $run->warnings_count + array_sum(array_column($stats, 'warnings')),
            'missing_refs_count' => $run->missing_refs_count + array_sum(array_column($stats, 'missing_refs')),
        ]);

        $run->refresh();
        if ($run->shouldStopTransfer()) {
            return;
        }

        if ($result['has_more']) {
            self::dispatch($this->runId, $result['next_before_id'])->onQueue('client-transfer');

            return;
        }

        ValidateSeoImportJob::dispatch($this->runId)->onQueue('client-transfer');
    }

    public function failed(\Throwable $e): void
    {
        $run = ClientTransferRun::query()->where('run_id', $this->runId)->first();
        if ($run !== null && ! $run->isCancelled()) {
            $run->markFailed($e->getMessage());
        }
    }
}
