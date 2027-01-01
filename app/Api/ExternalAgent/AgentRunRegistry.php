<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\Auth\ApiKeyHasher;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActionEffects;
use App\Api\ExternalAgent\Contracts\ExternalAgentRunPolicy;
use App\Models\ExternalAgentConnection;
use App\Models\ExternalAgentRun;
use App\Models\ExternalAgentRunAction;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Runs of the Native Desktop Agent and their short-lived tokens (AG-02 P17A). The websites, the prohibitions and the
 * level of a run live here, not in what the Desktop or a model sends. They can only become narrower: not by asking for a
 * new token, not by a following run, not by leaving a header out.
 */
final class AgentRunRegistry
{
    public const TOKEN_SCHEME = 'ext_run_';

    public function __construct(
        private readonly ApiKeyHasher $hasher,
        private readonly ExternalAgentResourceScope $scope,
    ) {}

    public static function setting(string $key): mixed
    {
        return config('external_agent.agent_runs.'.$key);
    }

    public function available(): bool
    {
        if (! (bool) self::setting('enabled') || ! app()->bound(ExternalAgentRunPolicy::class) || ! app()->bound(ExternalAgentManagerActionEffects::class)) {
            return false;
        }
        try {
            return Schema::connection((new ExternalAgentRun)->getConnectionName())->hasTable('external_agent_runs');
        } catch (\Throwable) {
            return false;
        }
    }

    public function maxLevel(): int
    {
        return max(0, min(2, (int) self::setting('max_level')));
    }

    /** @return array{enabled: bool, max_level: int, token_minutes: int} what the Desktop is told about this server */
    public function describe(): array
    {
        $on = $this->available();

        return ['enabled' => $on, 'max_level' => $on ? $this->maxLevel() : 0, 'token_minutes' => $this->tokenMinutes()];
    }

    /**
     * Registers a run, or gives a run that is still open a new token. The old token stops working at once.
     *
     * @param  array<string, mixed>  $input
     * @return array{run: ExternalAgentRun, token: string, created: bool}
     */
    public function register(ExternalAgentConnection $connection, int $userId, array $input): array
    {
        $clientRunId = is_string($input['client_run_id'] ?? null) ? $input['client_run_id'] : '';
        if (preg_match('/^run_[A-Za-z0-9_-]{6,80}$/', $clientRunId) !== 1) {
            throw new AgentRunRefusal('run_invalid');
        }
        $siteIds = $this->siteList($input['site_ids'] ?? null);
        $asked = $this->constraintsIn($input['constraints'] ?? []);
        $level = filter_var($input['level'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2]]);
        if ($level === false) {
            throw new AgentRunRefusal('run_invalid');
        }
        if ($level > $this->maxLevel()) {
            throw new AgentRunRefusal('run_level', null, ['max_level' => $this->maxLevel()]);
        }
        if (array_diff($siteIds, $this->scope->effectiveSiteIds($connection)) !== []) {
            throw new AgentRunRefusal('run_scope');
        }
        $parentRef = (string) ($input['parent_run_ref'] ?? '');

        try {
            $out = $this->db()->transaction(fn (): array => $this->store($connection, $userId, $clientRunId, $parentRef, $siteIds, $asked, $level));
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Two windows registered the same run at the same moment: the second one is a new token for it.
            $out = $this->db()->transaction(fn (): array => $this->store($connection, $userId, $clientRunId, $parentRef, $siteIds, $asked, $level));
        }
        Log::info('agent_run.registered', ['run' => $out['run']->run_ref, 'connection' => $connection->id, 'created' => $out['created'], 'sites' => count($out['run']->siteIds()), 'constraints' => $out['run']->constraintList(), 'level' => $out['run']->level]);

        return $out;
    }

    /** @return array{run: ExternalAgentRun, token: string, created: bool} */
    private function store(ExternalAgentConnection $connection, int $userId, string $clientRunId, string $parentRef, array $siteIds, array $asked, int $level): array
    {
        $run = ExternalAgentRun::query()->where('connection_id', $connection->id)->where('client_run_id', $clientRunId)->lockForUpdate()->first();
        [$token, $issued] = $this->issue();
        if ($run !== null) {
            if ($run->actor_user_id !== $userId) {
                throw new AgentRunRefusal('run_not_found');
            }
            if (! $run->isOpen()) {
                throw new AgentRunRefusal('run_closed');
            }
            if (array_diff($siteIds, $run->siteIds()) !== []) {
                throw new AgentRunRefusal('run_scope', 'Cấp lại mã không được thêm website cho lượt chạy.');
            }
            if ($level > $run->level) {
                throw new AgentRunRefusal('run_level', 'Cấp lại mã không được nâng quyền của lượt chạy.', ['max_level' => min($run->level, $this->maxLevel())]);
            }
            $run->forceFill($issued + ['site_ids' => $siteIds, 'constraints' => $this->merge($run->constraintList(), $asked), 'level' => $level])->save();
            $this->voidBroken([$run->id], $run->constraintList());

            return ['run' => $run, 'token' => $token, 'created' => false];
        }
        $parent = null;
        if ($parentRef !== '') {
            $parent = ExternalAgentRun::query()->where('run_ref', $parentRef)->lockForUpdate()->first();
            if ($parent === null || $parent->connection_id !== (int) $connection->id || $parent->actor_user_id !== $userId) {
                throw new AgentRunRefusal('run_parent');
            }
            if (array_diff($siteIds, $parent->siteIds()) !== []) {
                throw new AgentRunRefusal('run_scope', 'Lượt sau không được thêm website so với lượt trước.');
            }
            if ($level > $parent->level) {
                throw new AgentRunRefusal('run_level', 'Lượt sau không được có quyền cao hơn lượt trước.', ['max_level' => min($parent->level, $this->maxLevel())]);
            }
            $asked = $this->merge($parent->constraintList(), $asked);
            // A new order of the same conversation: what was waiting for a yes is no longer what the person wants.
            $this->voidProposals($this->family($parent));
        }
        $run = ExternalAgentRun::query()->create($issued + [
            'run_ref' => 'ar_'.Str::lower((string) Str::ulid()), 'connection_id' => $connection->id, 'account_owner_id' => (int) $connection->account_owner_id, 'actor_user_id' => $userId,
            'client_run_id' => $clientRunId, 'parent_run_id' => $parent?->id, 'site_ids' => $siteIds, 'constraints' => $asked, 'level' => $level, 'status' => ExternalAgentRun::OPEN,
        ]);

        return ['run' => $run, 'token' => $token, 'created' => true];
    }

    /** The run of a token. A token nobody knows and one that ran out get the same answer. */
    public function resolve(string $token): ExternalAgentRun
    {
        if (! $this->available()) {
            throw new AgentRunRefusal('agent_runs_unavailable');
        }
        $run = preg_match('/^(ext_run_[a-f0-9]{8})_[A-Za-z0-9_-]{20,80}$/', $token, $m) === 1
            ? ExternalAgentRun::query()->where('token_prefix', $m[1])->first() : null;
        if ($run === null || ! $this->hasher->verify($token, (string) $run->token_hash)) {
            throw new AgentRunRefusal('run_expired');
        }
        if (! $run->isOpen()) {
            throw new AgentRunRefusal('run_closed');
        }
        if ($run->expires_at === null || $run->expires_at->isPast()) {
            throw new AgentRunRefusal('run_expired');
        }
        if ($run->last_used_at === null || $run->last_used_at->diffInSeconds(now(), true) >= 60) {
            ExternalAgentRun::query()->whereKey($run->id)->update(['last_used_at' => now()]);
        }

        return $run;
    }

    /** A run of this key and this person; anything else does not exist for them. */
    public function find(ExternalAgentConnection $connection, int $userId, string $runRef): ExternalAgentRun
    {
        $run = ExternalAgentRun::query()->where('run_ref', $runRef)->where('connection_id', $connection->id)->where('actor_user_id', $userId)->first();

        return $run ?? throw new AgentRunRefusal('run_not_found');
    }

    public function knows(ExternalAgentConnection $connection, string $clientRunId): bool
    {
        return $clientRunId !== '' && $this->available() && ExternalAgentRun::query()->where('connection_id', $connection->id)->where('client_run_id', $clientRunId)->exists();
    }

    /** Prohibitions are only added. They also reach the runs that follow this one and are still open. */
    public function forbid(ExternalAgentRun $run, mixed $given): ExternalAgentRun
    {
        $more = $this->constraintsIn($given);
        $this->db()->transaction(function () use ($run, $more): void {
            foreach (ExternalAgentRun::query()->whereIn('id', [$run->id, ...$this->descendants([$run->id])])->orderBy('id')->lockForUpdate()->get() as $r) {
                if (! $r->isOpen()) {
                    if ($r->id === $run->id) {
                        throw new AgentRunRefusal('run_closed');
                    }

                    continue;
                }
                $r->forceFill(['constraints' => $this->merge($r->constraintList(), $more)])->save();
                $this->voidBroken([$r->id], $r->constraintList());
            }
        });

        return $run->refresh();
    }

    /** @return array{voided: int, executing: int} */
    public function close(ExternalAgentRun $run): array
    {
        return $this->end([$run->id], ExternalAgentRun::CLOSED);
    }

    /**
     * Stops the run and every run that follows it. A write already confirmed is not undone by this: it is counted.
     *
     * @return array{voided: int, executing: int}
     */
    public function cancel(ExternalAgentRun $run): array
    {
        return $this->end([$run->id, ...$this->descendants([$run->id])], ExternalAgentRun::CANCELLED);
    }

    /** @param list<int> $ids @return array{voided: int, executing: int} */
    private function end(array $ids, string $status): array
    {
        return $this->db()->transaction(function () use ($ids, $status): array {
            // The same rows a confirmation locks: it either finished its decision before, or finds the run ended.
            ExternalAgentRun::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
            ExternalAgentRun::query()->whereIn('id', $ids)->where('status', ExternalAgentRun::OPEN)->update(['status' => $status, 'closed_at' => now(), 'updated_at' => now()]);

            return ['voided' => $this->voidProposals($ids), 'executing' => ExternalAgentRunAction::query()->whereIn('run_id', $ids)->where('status', ExternalAgentRunAction::EXECUTING)->count()];
        });
    }

    /** @param list<int> $runIds */
    public function voidProposals(array $runIds): int
    {
        return ExternalAgentRunAction::query()->whereIn('run_id', $runIds)->where('status', ExternalAgentRunAction::PROPOSED)
            ->update(['status' => ExternalAgentRunAction::VOID, 'error_code' => 'run_closed', 'finished_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<int> $runIds @param list<string> $constraints */
    private function voidBroken(array $runIds, array $constraints): void
    {
        foreach (ExternalAgentRunAction::query()->whereIn('run_id', $runIds)->where('status', ExternalAgentRunAction::PROPOSED)->whereNull('undo_of_id')->get() as $action) {
            if ($this->broken($constraints, (array) $action->effects) !== []) {
                $action->forceFill(['status' => ExternalAgentRunAction::VOID, 'error_code' => 'run_constraint', 'finished_at' => now()])->save();
            }
        }
    }

    /** @param list<string> $constraints @param list<string> $effects @return list<string> prohibitions these effects go against */
    public function broken(array $constraints, array $effects): array
    {
        $known = app(ExternalAgentManagerActionEffects::class)->constraints();

        return array_values(array_filter($constraints, static fn (string $c): bool => ! isset($known[$c]) || array_intersect($known[$c], $effects) !== []));
    }

    /** @param list<int> $ids @return list<int> every run that came after these, at any depth */
    public function descendants(array $ids): array
    {
        $seen = $ids;
        for ($next = $ids; $next !== [];) {
            $next = array_values(array_diff(ExternalAgentRun::query()->whereIn('parent_run_id', $next)->pluck('id')->map(static fn ($id): int => (int) $id)->all(), $seen));
            $seen = [...$seen, ...$next];
        }

        return array_values(array_diff($seen, $ids));
    }

    /** @return list<int> every run of the conversation */
    private function family(ExternalAgentRun $run): array
    {
        $root = $run;
        for ($i = 0; $root->parent_run_id !== null && $i < 500; $i++) {
            $up = ExternalAgentRun::query()->find($root->parent_run_id);
            if ($up === null) {
                break;
            }
            $root = $up;
        }

        return [$root->id, ...$this->descendants([$root->id])];
    }

    /** @return list<int> */
    private function siteList(mixed $given): array
    {
        if (! is_array($given) || $given === [] || count($given) > 200) {
            throw new AgentRunRefusal('run_invalid');
        }
        $out = [];
        foreach ($given as $id) {
            $n = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($n === false) {
                throw new AgentRunRefusal('run_invalid');
            }
            $out[$n] = $n;
        }
        sort($out);

        return array_values($out);
    }

    /** @return list<string> */
    private function constraintsIn(mixed $given): array
    {
        if (! is_array($given)) {
            throw new AgentRunRefusal('run_invalid');
        }
        $given = array_values(array_unique(array_map(static fn ($c): string => is_string($c) ? trim($c) : '', $given)));
        if (array_diff($given, array_keys(app(ExternalAgentManagerActionEffects::class)->constraints())) !== []) {
            throw new AgentRunRefusal('run_constraint_invalid');
        }

        return $given;
    }

    /** @return list<string> */
    private function merge(array $a, array $b): array
    {
        $all = array_values(array_unique([...$a, ...$b]));
        sort($all);

        return $all;
    }

    /** @return array{0: string, 1: array<string, mixed>} the raw token (shown once) and what is stored of it */
    private function issue(): array
    {
        do {
            $prefix = self::TOKEN_SCHEME.bin2hex(random_bytes(4));
        } while (ExternalAgentRun::query()->where('token_prefix', $prefix)->exists());
        $token = $prefix.'_'.rtrim(strtr(base64_encode(random_bytes(30)), '+/', '-_'), '=');

        return [$token, ['token_prefix' => $prefix, 'token_hash' => $this->hasher->hash($token), 'expires_at' => now()->addMinutes($this->tokenMinutes())]];
    }

    private function tokenMinutes(): int
    {
        return max(1, min(240, (int) (self::setting('token_minutes') ?: 60)));
    }

    private function db(): Connection
    {
        return DB::connection((new ExternalAgentRun)->getConnectionName());
    }
}
