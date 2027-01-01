<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Api\ExternalAgent\AgentRunRegistry;
use App\Models\ExternalAgentRun;
use App\Models\ExternalAgentRunAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Owner decision Q5 (2027-01-01): runs without a proposal 30 days, with one 12 months, never one whose outcome is unknown. */
final class ExternalAgentPruneRunsCommand extends Command
{
    protected $signature = 'external-agent:prune-runs {--dry-run : Only count}';

    protected $description = 'Remove old runs of the Desktop Agent and their proposals';

    public function handle(AgentRunRegistry $runs): int
    {
        if (! $runs->available()) {
            $this->info('Agent runs are off: nothing to do.');

            return self::SUCCESS;
        }
        $idle = static fn ($q, $before) => $q->where('updated_at', '<', $before)->where(static fn ($w) => $w->whereNull('last_used_at')->orWhere('last_used_at', '<', $before));
        $plain = $idle(ExternalAgentRun::query()->whereDoesntHave('actions'), now()->subDays((int) (AgentRunRegistry::setting('keep_days') ?: 30)))->pluck('id');
        $keep = now()->subMonthsNoOverflow((int) (AgentRunRegistry::setting('keep_months_with_actions') ?: 12));
        $decided = $idle(ExternalAgentRun::query()->whereHas('actions')->whereDoesntHave('actions', static fn ($q) => $q->where('status', ExternalAgentRunAction::EXECUTING)->orWhere('updated_at', '>=', $keep)), $keep)->pluck('id');
        if (! $this->option('dry-run')) {
            foreach ($plain->concat($decided)->chunk(500) as $ids) {
                DB::connection((new ExternalAgentRun)->getConnectionName())->transaction(static function () use ($ids): void {
                    // Looked at again under the lock: a write may have been confirmed in the meantime.
                    ExternalAgentRun::query()->whereIn('id', $ids)->lockForUpdate()->get(['id']);
                    $busy = ExternalAgentRunAction::query()->whereIn('run_id', $ids)->where('status', ExternalAgentRunAction::EXECUTING)->pluck('run_id');
                    $gone = $ids->diff($busy);
                    ExternalAgentRunAction::query()->whereIn('run_id', $gone)->delete();
                    ExternalAgentRun::query()->whereIn('id', $gone)->delete();
                });
            }
        }
        $this->info(sprintf('%s: %d without a proposal, %d with one.', $this->option('dry-run') ? 'Would remove' : 'Removed', $plain->count(), $decided->count()));

        return self::SUCCESS;
    }
}
