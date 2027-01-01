<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActor;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerDataProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerWorkflowProvider;
use App\Api\ExternalAgent\Middleware\AuthenticateExternalAgent;
use App\Core\Permissions\SeoRoleAssignment;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Native Manager API (read-only): /api/v1/external-agent/manager/*.
 *
 * Every action re-verifies Manager-or-above for the connection user against live data (any audience),
 * and resolves the site scope per request (include/exclude). Nothing here writes business data:
 * plans/validate only checks targets. Responses use {data, availability} so a client can show
 * "unavailable" instead of inventing numbers.
 */
final class ExternalAgentManagerController
{
    public const ONLINE_WINDOW_MINUTES = 15;

    public function __construct(
        private readonly DesktopManagerAccess $access,
        private readonly ExternalAgentResourceScope $scope,
    ) {}

    public function session(Request $request): JsonResponse
    {
        [$context, $verdict, $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }
        /** @var User $user */
        $user = $verdict['user'];

        return $this->json([
            'schema' => 'native-manager.session.v1',
            'principal' => [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'role' => (string) $user->role,
                'seo_role' => $verdict['seo_role'],
                'manager' => true,
                'account_owner_id' => (int) $context->accountOwnerId(),
            ],
            'connection' => [
                'id' => $context->connectionId(),
                'name' => $context->connectionName(),
                'audience' => $context->connection->audienceType(),
                'read_only' => $context->isReadOnly(),
            ],
            'scope' => $this->scope->describe($context->connection),
            'agent_runs' => app(AgentRunRegistry::class)->describe(),
            'checked_at' => now()->toIso8601String(),
        ]);
    }

    public function metrics(Request $request): JsonResponse
    {
        [$context, , $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }

        $siteId = $this->siteIdFrom($request);
        if ($siteId === null) {
            return $this->error('site_required', 'site_id is required.', 422);
        }
        if (! $this->scope->allowsSite($context->connection, $siteId)) {
            return $this->error('external_agent_site_scope_denied', 'Requested site is outside this connection scope.', 403);
        }
        $language = $this->languageFrom($request);

        if (! app()->bound(ExternalAgentManagerDataProvider::class)) {
            return $this->json([
                'site_id' => $siteId,
                'data_language' => $language,
                'data' => (object) [],
                'availability' => $this->allUnavailable(
                    ['articles.without_internal_links', 'articles.with_internal_links', 'articles.internal_link_unknown', 'keywords.unassigned'],
                    'Product data provider is not installed.',
                ),
            ]);
        }

        $result = app(ExternalAgentManagerDataProvider::class)->metrics($siteId, $language);

        return $this->json([
            'site_id' => $siteId,
            'data_language' => $language,
            'data' => $result['data'] ?: (object) [],
            'availability' => $result['availability'] ?: (object) [],
        ]);
    }

    public function operations(Request $request): JsonResponse
    {
        [, $verdict, $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }

        $keys = ['queue.pending', 'queue.failed_24h', 'queue.by_queue', 'failed_jobs', 'schedule', 'events'];

        // Queue / failed-job / schedule metrics are system-wide (not tenant-filtered). Only a system administrator
        // may see them; an ordinary Manager gets "unavailable" until tenant filtering exists.
        if (! $this->isSystemAdministrator($verdict['user'] ?? null)) {
            return $this->json([
                'tenant_scoped' => false,
                'system_wide' => 'restricted',
                'data' => (object) [],
                'availability' => $this->allUnavailable($keys, 'System-wide operations metrics require a system administrator; tenant-scoped filtering is not supported yet.'),
            ]);
        }

        $detail = (string) config('external_agent.manager_operations', 'counts');
        if ($detail === 'off') {
            return $this->json([
                'data' => (object) [],
                'availability' => $this->allUnavailable($keys, 'Operations view is disabled by configuration.'),
            ]);
        }

        $data = ['queue' => []];
        $availability = [];

        [$queueData, $queueAvailability] = $this->queueStats($detail === 'detailed');
        $data['queue'] = $queueData['queue'];
        $data['failed_jobs'] = $queueData['failed_jobs'];
        $availability += $queueAvailability;

        [$schedule, $scheduleAvailability] = $this->scheduleStats();
        $data['schedule'] = $schedule;
        $availability['schedule'] = $scheduleAvailability;

        $data['events'] = [];
        $availability['events'] = ['status' => 'unavailable', 'reason' => 'No tenant-scoped operations event log exists yet.'];

        return $this->json([
            'tenant_scoped' => false,
            'system_wide' => 'allowed',
            'detail' => $detail,
            'data' => $data,
            'availability' => $availability,
        ]);
    }

    public function members(Request $request): JsonResponse
    {
        [$context, , $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }

        $ownerId = (int) $context->accountOwnerId();
        $users = User::query()
            ->where(static function ($q) use ($ownerId): void {
                $q->whereKey($ownerId)->orWhere('parent_id', $ownerId);
            })
            ->orderBy('id')
            ->get();
        $users = $users->reject(static fn (User $u): bool => $u->isSystemUser())->values();

        [$activity, $activityAvailable, $activityReason] = $this->sessionActivity($users->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $roles = app(SeoRoleAssignment::class);
        $cutoff = now()->subMinutes(self::ONLINE_WINDOW_MINUTES)->getTimestamp();

        $rows = [];
        $online = 0;
        foreach ($users as $user) {
            $last = $activity[(int) $user->id] ?? null;
            $isOnline = $activityAvailable ? ($last !== null && $last >= $cutoff) : null;
            if ($isOnline === true) {
                $online++;
            }
            $seoRole = $user->isOwner() ? User::SEO_ROLE_MANAGER : $this->safeRank($roles, $user);
            $rows[] = [
                'user_ref' => 'user:'.$user->id,
                'name' => (string) $user->name,
                'role' => $user->isOwner() ? 'owner' : ((string) $user->role).($seoRole ? ' · seo.'.$seoRole : ''),
                'status' => (string) ($user->status ?? ''),
                'online' => $isOnline,
                'last_activity_at' => $last !== null ? Carbon::createFromTimestamp($last)->toIso8601String() : null,
                'last_activity' => null,
            ];
        }

        $availability = [
            'total' => ['status' => 'ok'],
            'members' => ['status' => 'ok'],
            'online' => $activityAvailable ? ['status' => 'ok'] : ['status' => 'unavailable', 'reason' => $activityReason],
        ];

        return $this->json([
            'online_window_minutes' => self::ONLINE_WINDOW_MINUTES,
            'data' => [
                'total' => count($rows),
                'online' => $activityAvailable ? $online : null,
                'members' => $rows,
            ],
            'availability' => $availability,
        ]);
    }

    /**
     * Validates a Plan's typed targets against live data. Read-only: never applies anything.
     */
    public function validatePlan(Request $request): JsonResponse
    {
        [$context, , $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }

        $plan = $request->input('plan');
        if (! is_array($plan) || ! is_array($plan['steps'] ?? null)) {
            return $this->error('invalid_plan', 'plan with steps is required.', 422);
        }

        $effective = $this->scope->effectiveSiteIds($context->connection);
        $issues = [];
        $warnings = [];

        $scopeSiteIds = [];
        foreach ((array) ($plan['scope']['resource_ids'] ?? []) as $ref) {
            $id = $this->siteRefId($ref);
            if ($id === null) {
                $issues[] = ['step' => null, 'message' => 'Scope resource '.$this->clip($ref).' is not a site reference.'];

                continue;
            }
            if (! in_array($id, $effective, true)) {
                $issues[] = ['step' => null, 'message' => 'Website site:'.$id.' is outside this connection scope.'];

                continue;
            }
            $scopeSiteIds[] = $id;
        }

        $byType = [];
        $checked = 0;
        foreach (array_slice($plan['steps'], 0, 200) as $step) {
            if (! is_array($step)) {
                continue;
            }
            $stepId = $this->clip($step['id'] ?? null);
            $type = strtolower(trim((string) ($step['target']['type'] ?? '')));
            $id = trim((string) ($step['target']['id'] ?? ''));
            if ($type === 'site') {
                $sid = $this->siteRefId($id);
                if ($sid === null || ! in_array($sid, $effective, true)) {
                    $issues[] = ['step' => $stepId, 'message' => 'Target '.$this->clip($id).' is outside this connection scope.'];
                } elseif ($scopeSiteIds !== [] && ! in_array($sid, $scopeSiteIds, true)) {
                    $issues[] = ['step' => $stepId, 'message' => 'Target '.$this->clip($id).' is not in the plan scope.'];
                }
                $checked++;

                continue;
            }
            if ($type === 'template') {
                continue;
            }
            $byType[] = ['step' => $stepId, 'type' => $type, 'id' => $id];
        }

        if ($byType !== []) {
            if (count($scopeSiteIds) !== 1) {
                $warnings[] = ['step' => null, 'message' => 'Resource targets can only be checked when the plan scope names exactly one website.'];
            } elseif (! app()->bound(ExternalAgentManagerDataProvider::class)) {
                $warnings[] = ['step' => null, 'message' => 'Product data provider is not installed: resource targets were not checked.'];
            } else {
                $targets = array_map(static fn (array $t): array => ['type' => $t['type'], 'id' => $t['id']], $byType);
                $results = app(ExternalAgentManagerDataProvider::class)->checkTargets($scopeSiteIds[0], $targets);
                foreach ($byType as $t) {
                    $key = $t['id'];
                    $res = $results[$key] ?? ['status' => 'unchecked'];
                    $status = (string) ($res['status'] ?? 'unchecked');
                    if ($status === 'ok') {
                        $checked++;
                    } elseif ($status === 'unchecked') {
                        $warnings[] = ['step' => $t['step'], 'message' => 'Target '.$this->clip($key).' was not checked: '.($res['reason'] ?? 'unsupported type').'.'];
                    } else {
                        $issues[] = ['step' => $t['step'], 'message' => 'Target '.$this->clip($key).' '.($status === 'outside_site' ? 'belongs to another website' : 'does not exist').'.'];
                        $checked++;
                    }
                }
            }
        }

        return $this->json([
            'schema' => 'native-manager.plan-validation.v1',
            'ok' => $issues === [],
            'issues' => $issues,
            'warnings' => $warnings,
            'checked' => $checked,
            'mutations' => 0,
        ]);
    }

    /**
     * Manager business workflows (D-60): Desktop Manager connection only, Manager-or-above re-verified on this
     * request, effective website scope passed to the provider, auth user = the verified Manager so existing
     * tenant guards (SeoAccessControl) apply unchanged. Product rules live in the bound provider.
     */
    public function workflow(Request $request, string $workflow, string $action): JsonResponse
    {
        [$context, $verdict, $deny] = $this->guard($request);
        if ($deny !== null) {
            return $deny;
        }
        if (! $context->isDesktopManager()) {
            return $this->error('desktop_manager_required', 'Manager workflows require a Desktop Manager connection.', 403);
        }
        if (preg_match('/^[a-z][a-z0-9-]{0,40}$/', $workflow) !== 1 || preg_match('/^[a-z][a-z0-9-]{0,40}$/', $action) !== 1) {
            return $this->error('unknown_action', 'Unknown workflow action.', 404);
        }
        if (! app()->bound(ExternalAgentManagerWorkflowProvider::class)) {
            return $this->error('workflow_unavailable', 'Product workflow provider is not installed.', 404);
        }
        $provider = app(ExternalAgentManagerWorkflowProvider::class);
        if (! in_array($workflow, $provider->workflows(), true)) {
            return $this->error('workflow_unavailable', 'Workflow is not available.', 404);
        }
        $refused = app(AgentRunConstraints::class)->refusal($request, $workflow, $action, $context->run?->constraintList() ?? []);
        if ($refused !== null) {
            return $this->error($refused['code'], $refused['message'], $refused['status']);
        }
        /** @var User $user */
        $user = $verdict['user'];
        $method = strtoupper($request->getMethod());
        $input = $method === 'GET' ? $request->query() : $request->json()->all();
        $input = is_array($input) ? $input : [];
        $gate = app(AgentRunGate::class);
        try {
            if ($context->run === null) {
                $gate->assertKeyMayAct($request, $context->connection);
            }
            $siteIds = $context->run === null
                ? array_values(array_map('intval', $this->scope->effectiveSiteIds($context->connection)))
                : $gate->before($request, $context->connection, $context->run, $workflow, $action, $input, $context->requestedSiteId);
        } catch (AgentRunRefusal $e) {
            return $this->error($e->reason, $e->getMessage(), $e->status);
        }
        $actor = new ExternalAgentManagerActor(
            (int) $user->id,
            $context->connectionId(),
            $siteIds,
            $verdict['seo_role'] ?? null,
            (int) ($context->connection->account_owner_id ?? 0) > 0
                ? (int) $context->connection->account_owner_id
                : null,
        );

        $previous = Auth::user();
        Auth::setUser($user);
        try {
            $result = $provider->handle($workflow, $action, $method, $input, $actor);
        } finally {
            if ($previous !== null) {
                Auth::setUser($previous);
            } else {
                Auth::forgetUser();
            }
        }

        if ($context->run !== null) {
            try {
                $result['body'] = $gate->after($context->connection, $context->run, $workflow, $action, (array) $result['body'], $siteIds);
            } catch (AgentRunRefusal $e) {
                return $this->error($e->reason, $e->getMessage(), $e->status);
            }
        }

        return response()->json($result['body'] ?: (object) [], (int) ($result['status'] ?? 200))->header('Cache-Control', 'no-store');
    }

    /**
     * @return array{0: ExternalAgentContext|null, 1: array{allowed: bool, reason: string|null, user: User|null, seo_role: string|null}|null, 2: JsonResponse|null}
     */
    private function guard(Request $request): array
    {
        $context = $request->attributes->get(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY);
        if (! $context instanceof ExternalAgentContext) {
            return [null, null, $this->error('external_agent_unauthorized', 'External Agent API key is required.', 401)];
        }
        $verdict = $this->access->evaluateConnection($context->connection);
        if (! $verdict['allowed']) {
            return [$context, $verdict, $this->error(DesktopManagerAccess::ERROR_CODE, 'Desktop Manager requires Manager or above for this account.', 403)];
        }

        return [$context, $verdict, null];
    }

    /**
     * @return array{0: array{queue: array<string, mixed>, failed_jobs: list<array<string, mixed>>}, 1: array<string, array{status: string, reason?: string}>}
     */
    private function queueStats(bool $detailed): array
    {
        $data = ['queue' => ['pending' => null, 'failed_24h' => null, 'by_queue' => (object) []], 'failed_jobs' => []];
        $availability = [];

        $default = (string) config('queue.default');
        $driver = (string) config("queue.connections.{$default}.driver");
        if ($driver === 'database') {
            try {
                $conn = config("queue.connections.{$default}.connection") ?: null;
                $table = (string) config("queue.connections.{$default}.table", 'jobs');
                if (Schema::connection($conn)->hasTable($table)) {
                    $rows = DB::connection($conn)->table($table)->select('queue', DB::raw('count(*) as c'))->groupBy('queue')->get();
                    $by = [];
                    foreach ($rows as $r) {
                        $by[(string) $r->queue] = (int) $r->c;
                    }
                    ksort($by);
                    $data['queue']['pending'] = array_sum($by);
                    $data['queue']['by_queue'] = $by === [] ? (object) [] : $by;
                    $availability['queue.pending'] = ['status' => 'ok'];
                    $availability['queue.by_queue'] = ['status' => 'ok'];
                } else {
                    $availability['queue.pending'] = $availability['queue.by_queue'] = ['status' => 'unavailable', 'reason' => 'Queue table not found.'];
                }
            } catch (\Throwable) {
                $availability['queue.pending'] = $availability['queue.by_queue'] = ['status' => 'unavailable', 'reason' => 'Queue table could not be read.'];
            }
        } else {
            $availability['queue.pending'] = $availability['queue.by_queue'] = ['status' => 'unavailable', 'reason' => 'Queue driver "'.$driver.'" is not inspectable from the API.'];
        }

        try {
            $fconn = config('queue.failed.database') ?: null;
            $ftable = (string) config('queue.failed.table', 'failed_jobs');
            if (Schema::connection($fconn)->hasTable($ftable)) {
                $since = now()->subDay();
                $data['queue']['failed_24h'] = (int) DB::connection($fconn)->table($ftable)->where('failed_at', '>=', $since)->count();
                $availability['queue.failed_24h'] = ['status' => 'ok'];
                if ($detailed) {
                    $recent = DB::connection($fconn)->table($ftable)->orderByDesc('failed_at')->limit(20)->get(['queue', 'payload', 'exception', 'failed_at']);
                    foreach ($recent as $r) {
                        $data['failed_jobs'][] = [
                            'failed_at' => (string) $r->failed_at,
                            'queue' => (string) $r->queue,
                            'job' => $this->jobName((string) $r->payload),
                            'error' => $this->exceptionClass((string) $r->exception),
                        ];
                    }
                    $availability['failed_jobs'] = ['status' => 'ok'];
                } else {
                    $availability['failed_jobs'] = ['status' => 'unavailable', 'reason' => 'Failed job details are hidden (external_agent.manager_operations=counts).'];
                }
            } else {
                $availability['queue.failed_24h'] = $availability['failed_jobs'] = ['status' => 'unavailable', 'reason' => 'Failed jobs table not found.'];
            }
        } catch (\Throwable) {
            $availability['queue.failed_24h'] = $availability['failed_jobs'] = ['status' => 'unavailable', 'reason' => 'Failed jobs could not be read.'];
        }

        return [$data, $availability];
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: array{status: string, reason?: string}}
     */
    private function scheduleStats(): array
    {
        try {
            $events = app(Schedule::class)->events();
        } catch (\Throwable) {
            $events = [];
        }
        if ($events === []) {
            return [[], ['status' => 'unavailable', 'reason' => 'Scheduler definitions are only loaded by the console kernel; no schedule snapshot is published to the API yet.']];
        }

        $rows = [];
        foreach (array_slice($events, 0, 100) as $event) {
            $command = (string) ($event->description ?: $event->command ?: 'closure');
            $command = preg_replace('/^.*artisan["\']?\s+/', '', $command) ?? $command;
            try {
                $next = $event->nextRunDate()->toIso8601String();
            } catch (\Throwable) {
                $next = null;
            }
            $rows[] = [
                'command' => mb_substr($command, 0, 120),
                'expression' => (string) $event->expression,
                'next_due_at' => $next,
                'last_run_at' => null,
                'state' => 'configured',
            ];
        }

        return [$rows, ['status' => 'ok']];
    }

    /**
     * @param  list<int>  $userIds
     * @return array{0: array<int, int>, 1: bool, 2: string|null}
     */
    private function sessionActivity(array $userIds): array
    {
        if ((string) config('session.driver') !== 'database') {
            return [[], false, 'Session driver is not database: online status cannot be determined.'];
        }
        try {
            $conn = config('session.connection') ?: null;
            $table = (string) config('session.table', 'sessions');
            if (! Schema::connection($conn)->hasTable($table) || $userIds === []) {
                return [[], $userIds !== [] ? false : true, 'Sessions table not found.'];
            }
            $rows = DB::connection($conn)->table($table)
                ->whereIn('user_id', $userIds)
                ->select('user_id', DB::raw('max(last_activity) as last'))
                ->groupBy('user_id')
                ->get();
            $out = [];
            foreach ($rows as $r) {
                $out[(int) $r->user_id] = (int) $r->last;
            }

            return [$out, true, null];
        } catch (\Throwable) {
            return [[], false, 'Sessions could not be read.'];
        }
    }

    /**
     * Root installation administration belongs to Main Owner, not legacy role=admin.
     */
    private function isSystemAdministrator(?User $user): bool
    {
        return $user !== null && $user->isMainOwner() && ! $user->isSystemUser();
    }

    private function safeRank(SeoRoleAssignment $roles, User $user): ?string
    {
        try {
            return $roles->resolveShortRank($user);
        } catch (\Throwable) {
            return null;
        }
    }

    private function jobName(string $payload): string
    {
        $decoded = json_decode($payload, true);
        $name = is_array($decoded) ? (string) ($decoded['displayName'] ?? $decoded['job'] ?? '') : '';
        $base = $name !== '' ? (strrchr($name, '\\') ?: $name) : 'unknown';

        return mb_substr(ltrim($base, '\\'), 0, 80);
    }

    /** Only the exception class (basename) is exposed: messages and traces may contain data. */
    private function exceptionClass(string $exception): string
    {
        if (preg_match('/^([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)/', $exception, $m) !== 1) {
            return 'unknown';
        }
        $base = strrchr($m[1], '\\') ?: $m[1];

        return mb_substr(ltrim($base, '\\'), 0, 80);
    }

    private function siteIdFrom(Request $request): ?int
    {
        $raw = $request->query('site_id', $request->input('site_id'));

        return $this->siteRefId($raw);
    }

    private function siteRefId(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }
        $value = trim((string) $raw);
        if (preg_match('/^site:(\d+)$/i', $value, $m) === 1) {
            $value = $m[1];
        }

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function languageFrom(Request $request): ?string
    {
        $lang = strtolower(trim((string) $request->query('data_language', '')));

        return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$|^all$/', $lang) === 1 ? $lang : null;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array{status: string, reason: string}>
     */
    private function allUnavailable(array $keys, string $reason): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = ['status' => 'unavailable', 'reason' => $reason];
        }

        return $out;
    }

    private function clip(mixed $value): string
    {
        return mb_substr(is_scalar($value) ? (string) $value : 'invalid', 0, 80);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function json(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store');
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status)->header('Cache-Control', 'no-store');
    }
}
