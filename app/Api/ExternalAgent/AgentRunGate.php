<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActionEffects;
use App\Api\ExternalAgent\Contracts\ExternalAgentRunPolicy;
use App\Models\ExternalAgentConnection;
use App\Models\ExternalAgentRun;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** What a run may do through the workflow door: read the listed actions, on its own websites, and nothing else (P17A). */
final class AgentRunGate
{
    public function __construct(
        private readonly ExternalAgentResourceScope $scope,
        private readonly AgentRunRegistry $runs,
    ) {}

    /** A call for a run made with the Manager key. A run the server knows has its own token and uses nothing else. */
    public function assertKeyMayAct(Request $request, ExternalAgentConnection $connection): void
    {
        $named = trim((string) $request->headers->get(AgentRunConstraints::RUN_HEADER, ''));
        if ($named !== '' && $this->runs->available() && ((bool) AgentRunRegistry::setting('require_run_token') || $this->runs->knows($connection, $named))) {
            throw new AgentRunRefusal('run_token_required');
        }
    }

    /**
     * The websites of the run, when every one of them is still inside the key. One that left stops the whole run: a
     * shorter list would silently change what the order is about.
     *
     * @return list<int>
     */
    public function sites(ExternalAgentConnection $connection, ExternalAgentRun $run): array
    {
        if (array_diff($run->siteIds(), $this->scope->effectiveSiteIds($connection)) !== []) {
            throw new AgentRunRefusal('run_scope', 'Một website của yêu cầu không còn trong quyền của bạn. Hãy ra lệnh lại.');
        }

        return $run->siteIds();
    }

    /** @param array<string, mixed> $input @return list<int> websites for the actor */
    public function before(Request $request, ExternalAgentConnection $connection, ExternalAgentRun $run, string $workflow, string $action, array $input, ?int $requestedSiteId): array
    {
        $named = trim((string) $request->headers->get(AgentRunConstraints::RUN_HEADER, ''));
        if ($named !== '' && $named !== $run->client_run_id) {
            throw new AgentRunRefusal('run_invalid');
        }
        $sites = $this->sites($connection, $run);
        $policy = app(ExternalAgentRunPolicy::class);
        // Two lists have to agree: the action is open to runs, and it is declared to change nothing at all.
        if ($policy->method($workflow, $action) !== strtoupper($request->getMethod()) || app(ExternalAgentManagerActionEffects::class)->effects($workflow, $action) !== []) {
            throw new AgentRunRefusal('run_action_not_allowed');
        }
        if (array_diff([...$policy->sitesNamed($input), ...($requestedSiteId !== null ? [$requestedSiteId] : [])], $sites) !== []) {
            throw new AgentRunRefusal('run_scope');
        }

        return $sites;
    }

    /**
     * Looks at what really came back, also from actions that read data shared by the whole account.
     *
     * @param  array<string, mixed>  $body
     * @param  list<int>  $sites
     * @return array<string, mixed>
     */
    public function after(ExternalAgentConnection $connection, ExternalAgentRun $run, string $workflow, string $action, array $body, array $sites): array
    {
        $others = Site::query()->where('user_id', (int) $connection->account_owner_id)->whereNotIn('id', $sites)->pluck('domain', 'id')->map(static fn ($d): string => mb_strtolower(trim((string) $d)))->all();
        $seen = app(ExternalAgentRunPolicy::class)->answer($workflow, $action, $body, $sites, $others);
        if ($seen['outside'] !== []) {
            Log::warning('agent_run.answer_outside_scope', ['run' => $run->run_ref, 'workflow' => $workflow, 'action' => $action, 'sites' => array_slice($seen['outside'], 0, 20)]);
            throw new AgentRunRefusal('run_scope', 'Kết quả có dữ liệu của website ngoài yêu cầu nên máy chủ không trả về.');
        }

        return $seen['body'];
    }
}
