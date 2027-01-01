<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActionEffects;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActor;
use App\Api\ExternalAgent\Contracts\ExternalAgentRunOperations;
use App\Models\ExternalAgentConnection;
use App\Models\ExternalAgentRun;
use App\Models\ExternalAgentRunAction as Action;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Proposals of an Agent run and what becomes of them (AG-02 P17B).
 *
 *   proposed → executing → done | failed          void · expired
 *
 * The run only proposes. The server makes the preview, keeps exactly that proposal, and writes it when the person says so
 * with the Manager key. `executing` means: only the product can tell. It is settled by asking the product for its receipt,
 * never by writing again.
 */
final class AgentRunActions
{
    /** A write with one of these is never open to an Agent, whatever the addon declares. */
    public const NEVER = ['approves', 'sends_wordpress', 'changes_settings', 'deletes', 'supersedes_plan'];

    public function __construct(
        private readonly AgentRunRegistry $runs,
        private readonly AgentRunGate $gate,
        private readonly DesktopManagerAccess $access,
        private readonly ExternalAgentResourceScope $scope,
    ) {}

    // ---- the Agent ------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $ask {workflow, action, input, idempotency_key} */
    public function propose(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, array $ask): Action
    {
        $workflow = is_string($ask['workflow'] ?? null) ? $ask['workflow'] : '';
        $name = is_string($ask['action'] ?? null) ? $ask['action'] : '';
        $key = is_string($ask['idempotency_key'] ?? null) ? $ask['idempotency_key'] : '';
        $input = $ask['input'] ?? null;
        $op = $this->operations()->describe($workflow, $name);
        if ($op === null || ! $op['proposable'] || array_intersect($op['effects'], self::NEVER) !== []
            || app(ExternalAgentManagerActionEffects::class)->effects($workflow, $name) !== $op['effects']) {
            throw new AgentRunRefusal('run_action_not_allowed');
        }
        if (preg_match('/^[A-Za-z0-9:_-]{8,100}$/', $key) !== 1 || ! is_array($input)) {
            throw new AgentRunRefusal('action_invalid');
        }
        if ($op['level'] < 1 || $op['level'] > min($run->level, $this->runs->maxLevel())) {
            throw new AgentRunRefusal('run_level');
        }
        $this->assertNotForbidden($run, $op['effects']);
        $asked = self::hash($input);
        $before = Action::query()->where('run_id', $run->id)->where('idempotency_key', $key)->first();
        if ($before !== null) {
            return $this->sameOrConflict($before, $asked);
        }

        $sites = $this->gate->sites($connection, $run);
        $actor = $this->actor($connection, $user, $sites);
        $kept = $this->operations()->normalize($workflow, $name, $input, $actor);
        if ($kept['site_ids'] === [] || array_diff($kept['site_ids'], $sites) !== []) {
            throw new AgentRunRefusal('run_scope');
        }

        try {
            return $this->store($run, $actor, $workflow, $name, $op['effects'], $kept['input'], $kept['site_ids'], ['idempotency_key' => $key, 'input_hash' => $asked]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return $this->sameOrConflict(Action::query()->where('run_id', $run->id)->where('idempotency_key', $key)->firstOrFail(), $asked);
        }
    }

    /** The proposal, and for a confirmed one without an outcome: what the product says became of it. */
    public function show(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, string $ref): Action
    {
        $action = $this->find($run, $ref);
        if ($action->status === Action::PROPOSED && $action->expires_at->isPast()) {
            $this->move($action, Action::PROPOSED, ['status' => Action::EXPIRED, 'error_code' => 'action_expired', 'finished_at' => now()]);
        }

        return $action->status === Action::EXECUTING ? $this->settle($action, $this->actor($connection, $user, array_map('intval', $action->site_ids))) : $action;
    }

    // ---- the person -----------------------------------------------------------------------------------------------------

    /**
     * Another choice of the items, or the same one looked at again: a new preview and a new proposal. The old one is void.
     *
     * @param  mixed  $keys
     */
    public function select(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, string $ref, mixed $keys): Action
    {
        $old = $this->find($run, $ref);
        $again = in_array($old->status, [Action::PROPOSED, Action::EXPIRED], true) || ($old->status === Action::FAILED && $old->error_code === 'action_changed');
        if (! $again || $old->undo_of_id !== null) {
            throw new AgentRunRefusal('action_void');
        }
        if (! is_array($keys) || count($keys) > 500 || array_filter($keys, static fn ($k): bool => ! is_string($k)) !== []) {
            throw new AgentRunRefusal('action_invalid');
        }
        $this->assertNotForbidden($run, $old->effects);
        $input = $this->operations()->select($old->workflow, $old->action, $old->input, array_values(array_unique($keys)));

        return $this->store($run, $this->actor($connection, $user, $this->gate->sites($connection, $run)), $old->workflow, $old->action, $old->effects, $input, array_map('intval', $old->site_ids),
            ['idempotency_key' => 'again:'.Str::ulid(), 'input_hash' => $old->input_hash, 'supersedes_id' => $old->id]);
    }

    /** Proposes to take a finished write back. What cannot be taken back any more is named in the preview. */
    public function undo(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, string $ref): Action
    {
        $done = $this->find($run, $ref);
        $undo = $done->status === Action::DONE ? ($this->operations()->describe($done->workflow, $done->action)['undo'] ?? null) : null;
        $op = $undo !== null ? $this->operations()->describe($done->workflow, $undo) : null;
        if ($op === null) {
            throw new AgentRunRefusal('undo_unavailable');
        }
        $sites = array_map('intval', $done->site_ids);
        $this->assertInScope($connection, $sites);
        $input = $this->operations()->undoInput($done->workflow, $done->action, $done->action_ref, $done->input, (array) $done->result);

        return $this->store($run, $this->actor($connection, $user, $sites), $done->workflow, $undo, $op['effects'], $input, $sites, ['idempotency_key' => 'undo:'.Str::ulid(), 'input_hash' => self::hash($input), 'undo_of_id' => $done->id]);
    }

    /**
     * Writes exactly the proposal the person saw. Called twice, also at the same moment: one write. The second call gets its
     * result, or `executing` while the first one is still at work.
     */
    public function confirm(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, string $ref, string $actionHash): Action
    {
        $action = $this->take($connection, $run, $user, $ref, $actionHash);
        if ($action->status !== Action::EXECUTING || ! $action->wasChanged('status')) {
            return $action; // somebody confirmed it before: that answer
        }
        // The same websites as when the preview was made, otherwise it could not be compared.
        $actor = $this->actor($connection, $user, $action->undo_of_id !== null ? array_map('intval', $action->site_ids) : array_values(array_intersect($run->siteIds(), $this->scope->effectiveSiteIds($connection))));
        $agreed = function (array $preview) use ($action, $connection, $run, $user): void {
            $this->assertStillAllowed($connection, $run, $user, $action);
            if (! hash_equals($action->preview_hash, self::previewHash($preview))) {
                throw new AgentRunRefusal('action_changed');
            }
        };
        try {
            $result = $this->as($user, fn (): array => $this->operations()->execute($action->workflow, $action->action, $action->action_ref, $action->input, $agreed, $actor));
        } catch (AgentRunRefusal $e) {
            // Thrown inside the transaction of the product: rolled back, so nothing was written.
            $this->finish($action, Action::FAILED, null, $e->reason);
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('agent_run.action_lost', ['action' => $action->action_ref, 'error' => $e::class]);

            return $this->settle($action, $actor, true);
        }

        return $this->finish($action, Action::DONE, $result);
    }

    /** Moves the proposal to `executing` for one caller, with the run locked: a stop or a new prohibition came before, or comes after. */
    private function take(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, string $ref, string $actionHash): Action
    {
        $action = $this->find($run, $ref);
        if ($action->status === Action::EXECUTING) {
            return $this->settle($action, $this->actor($connection, $user, array_map('intval', $action->site_ids)));
        }
        if (! hash_equals($action->action_hash, $actionHash)) {
            throw new AgentRunRefusal('action_changed');
        }

        return DB::connection($action->getConnectionName())->transaction(function () use ($connection, $run, $user, $action): Action {
            $live = ExternalAgentRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $action = Action::query()->whereKey($action->id)->lockForUpdate()->firstOrFail();
            if (in_array($action->status, [Action::DONE, Action::EXECUTING], true)) {
                return $action;
            }
            match ($action->status) {
                Action::VOID => throw new AgentRunRefusal($action->error_code === 'run_constraint' ? 'run_constraint' : 'action_void'),
                Action::EXPIRED => throw new AgentRunRefusal('action_expired'),
                Action::FAILED => throw new AgentRunRefusal($action->error_code === 'action_changed' ? 'action_changed' : 'action_failed'),
                default => null,
            };
            if ($action->expires_at->isPast()) {
                throw new AgentRunRefusal('action_expired');
            }
            $this->assertStillAllowed($connection, $live, $user, $action);
            $action->forceFill(['status' => Action::EXECUTING, 'confirmed_by' => (int) $user->id, 'confirmed_at' => now()])->save();

            return $action;
        });
    }

    /** Checked when the person confirms and once more inside the transaction that writes. */
    private function assertStillAllowed(ExternalAgentConnection $connection, ExternalAgentRun $run, User $user, Action $action): void
    {
        $live = ExternalAgentConnection::query()->find($connection->id);
        $verdict = $live !== null && ! $live->isKeyRevoked() && $live->isActive() ? $this->access->evaluateConnection($live) : ['allowed' => false, 'user' => null];
        if (! $verdict['allowed'] || (int) $verdict['user']?->id !== (int) $user->id) {
            throw new AgentRunRefusal('manager_lost');
        }
        $sites = array_map('intval', $action->site_ids);
        $this->assertInScope($live, $sites);
        if ($action->undo_of_id !== null) {
            return; // the person takes their own work back: also after the run ended, also when proposing was switched off
        }
        $run = ExternalAgentRun::query()->findOrFail($run->id);
        if (! $run->isOpen() && $action->status === Action::PROPOSED) {
            throw new AgentRunRefusal('run_closed');
        }
        if (array_diff($sites, $run->siteIds()) !== []) {
            throw new AgentRunRefusal('run_scope');
        }
        if (($this->operations()->describe($action->workflow, $action->action)['level'] ?? 99) > min($run->level, $this->runs->maxLevel())) {
            throw new AgentRunRefusal('run_level');
        }
        $this->assertNotForbidden($run, $action->effects);
    }

    // ---- outcome --------------------------------------------------------------------------------------------------------

    /**
     * Asks the product about a write that was confirmed and never answered. Its receipt says done. Without a receipt it may
     * still be on its way, so only after a while (or right after it failed here) it is sealed: it can never happen any more.
     * When the product cannot be asked it stays `executing`. Nothing is ever written again from here.
     */
    private function settle(Action $action, ExternalAgentManagerActor $actor, bool $mine = false): Action
    {
        try {
            $result = $this->operations()->written($action->action_ref);
            if ($result === null) {
                $wait = (int) (AgentRunRegistry::setting('settle_after_seconds') ?: 120);
                if (! $mine && $action->confirmed_at->copy()->addSeconds($wait)->isFuture()) {
                    return $action;
                }
                $result = $this->operations()->seal($action->workflow, $action->action, $action->action_ref, $actor);
                if ($result === null) {
                    return $this->finish($action, Action::FAILED, null, 'action_failed');
                }
            }

            return $this->finish($action, Action::DONE, $result);
        } catch (\Throwable $e) {
            Log::warning('agent_run.action_unclear', ['action' => $action->action_ref, 'error' => $e::class]);

            return $action;
        }
    }

    /** @param array<string, mixed>|null $result */
    private function finish(Action $action, string $status, ?array $result, ?string $error = null): Action
    {
        $patch = ['status' => $status, 'result' => $result, 'error_code' => $error, 'finished_at' => now()];
        try {
            $this->move($action, Action::EXECUTING, $patch);
        } catch (\Throwable $e) {
            // The product knows the truth and so does this answer; the row is brought in line the next time it is asked.
            Log::warning('agent_run.action_not_marked', ['action' => $action->action_ref, 'status' => $status, 'error' => $e::class]);
            $action->forceFill($patch);
        }
        Log::info('agent_run.action', ['action' => $action->action_ref, 'operation' => $action->workflow.'.'.$action->action, 'status' => $action->status, 'error' => $action->error_code, 'by' => $action->confirmed_by]);

        return $action;
    }

    /** @param array<string, mixed> $patch */
    private function move(Action $action, string $from, array $patch): void
    {
        $row = (new Action)->forceFill($patch)->getAttributes();
        Action::query()->whereKey($action->id)->where('status', $from)->update($row + ['updated_at' => now()]);
        $action->refresh();
    }

    // ---- parts ----------------------------------------------------------------------------------------------------------

    /**
     * @param  list<string>  $effects
     * @param  array<string, mixed>  $input
     * @param  list<int>  $sites
     * @param  array<string, mixed>  $more
     */
    private function store(ExternalAgentRun $run, ExternalAgentManagerActor $actor, string $workflow, string $name, array $effects, array $input, array $sites, array $more): Action
    {
        $preview = $this->operations()->preview($workflow, $name, $input, $actor);
        if ((int) ($preview['count'] ?? 0) < 1) {
            throw new AgentRunRefusal(isset($more['undo_of_id']) ? 'undo_unavailable' : 'action_empty', null, ['preview' => $preview]);
        }
        $undo = isset($more['undo_of_id']);
        $hash = self::previewHash($preview);

        return DB::connection($run->getConnectionName())->transaction(function () use ($run, $workflow, $name, $effects, $input, $sites, $more, $preview, $hash, $undo): Action {
            $live = ExternalAgentRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if (! $undo && ! $live->isOpen()) {
                throw new AgentRunRefusal('run_closed');
            }
            if (! $undo) {
                $this->assertNotForbidden($live, $effects);
            }
            // One question to the person at a time: what this run was still asking is replaced.
            Action::query()->where('run_id', $run->id)->where('status', Action::PROPOSED)->update(['status' => Action::VOID, 'error_code' => 'action_void', 'finished_at' => now(), 'updated_at' => now()]);
            return Action::query()->create($more + [
                'action_ref' => 'aa_'.Str::lower((string) Str::ulid()), 'run_id' => $run->id, 'workflow' => $workflow, 'action' => $name, 'input' => $input, 'site_ids' => $sites, 'effects' => $effects,
                'constraints' => $live->constraintList(), 'preview' => $preview, 'preview_hash' => $hash, 'status' => Action::PROPOSED,
                'action_hash' => self::hash([$workflow, $name, $input, $sites, $live->constraintList(), $hash]), 'expires_at' => now()->addMinutes(max(1, (int) (AgentRunRegistry::setting('proposal_minutes') ?: 10))),
            ]);
        });
    }

    private function find(ExternalAgentRun $run, string $ref): Action
    {
        return Action::query()->where('run_id', $run->id)->where('action_ref', $ref)->first() ?? throw new AgentRunRefusal('action_not_found');
    }

    private function sameOrConflict(Action $action, string $asked): Action
    {
        return hash_equals($action->input_hash, $asked) ? $action : throw new AgentRunRefusal('action_conflict');
    }

    /** @param list<string> $effects */
    private function assertNotForbidden(ExternalAgentRun $run, array $effects): void
    {
        if ($this->runs->broken($run->constraintList(), $effects) !== []) {
            throw new AgentRunRefusal('run_constraint');
        }
    }

    /** @param list<int> $sites */
    private function assertInScope(ExternalAgentConnection $connection, array $sites): void
    {
        if (array_diff($sites, $this->scope->effectiveSiteIds($connection)) !== []) {
            throw new AgentRunRefusal('run_scope');
        }
    }

    /** @param list<int> $sites */
    private function actor(ExternalAgentConnection $connection, User $user, array $sites): ExternalAgentManagerActor
    {
        return new ExternalAgentManagerActor((int) $user->id, (int) $connection->id, $sites, null, (int) $connection->account_owner_id ?: null);
    }

    private function operations(): ExternalAgentRunOperations
    {
        return app()->bound(ExternalAgentRunOperations::class) ? app(ExternalAgentRunOperations::class) : throw new AgentRunRefusal('run_action_not_allowed');
    }

    /** The product may look at the signed-in user, as in every other Manager workflow. */
    private function as(User $user, \Closure $do): array
    {
        $previous = Auth::user();
        Auth::setUser($user);
        try {
            return $do();
        } finally {
            $previous !== null ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    /** @param array<string, mixed> $preview */
    public static function previewHash(array $preview): string
    {
        unset($preview['context']);

        return self::hash($preview);
    }

    /** @param array<int|string, mixed> $value */
    public static function hash(array $value): string
    {
        $sort = static function (mixed $v) use (&$sort): mixed {
            if (! is_array($v)) {
                return $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($sort, $v);
        };

        return hash('sha256', (string) json_encode($sort($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
