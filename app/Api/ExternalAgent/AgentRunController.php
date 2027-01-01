<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Middleware\AuthenticateExternalAgent;
use App\Models\ExternalAgentRun;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Runs of the Native Desktop Agent: /api/v1/external-agent/manager/runs (AG-02 P17). Who may call what:
 *   Manager key only   register, choose, confirm, undo: everything that decides something for the person
 *   token of the run   add a prohibition, close, cancel, propose, ask for an outcome
 */
final class AgentRunController
{
    public function __construct(
        private readonly DesktopManagerAccess $access,
        private readonly AgentRunRegistry $runs,
    ) {}

    public function register(Request $request): JsonResponse
    {
        return $this->answer($request, true, null, function (ExternalAgentContext $context, User $user) use ($request): array {
            $out = $this->runs->register($context->connection, (int) $user->id, (array) $request->json()->all());

            return $this->view($out['run']) + ['token' => $out['token'], 'created' => $out['created']];
        });
    }

    public function constraints(Request $request, string $run): JsonResponse
    {
        return $this->answer($request, false, $run, fn (ExternalAgentContext $c, User $u, ExternalAgentRun $r): array => $this->view($this->runs->forbid($r, $request->json('constraints'))));
    }

    public function close(Request $request, string $run): JsonResponse
    {
        return $this->answer($request, false, $run, fn (ExternalAgentContext $c, User $u, ExternalAgentRun $r): array => $this->runs->close($r) + $this->view($r->refresh()));
    }

    public function cancel(Request $request, string $run): JsonResponse
    {
        return $this->answer($request, false, $run, fn (ExternalAgentContext $c, User $u, ExternalAgentRun $r): array => $this->runs->cancel($r) + $this->view($r->refresh()));
    }

    /** @return array<string, mixed> */
    private function view(ExternalAgentRun $run): array
    {
        return ['run_ref' => $run->run_ref, 'client_run_id' => $run->client_run_id, 'site_ids' => $run->siteIds(), 'constraints' => $run->constraintList(), 'level' => $run->level, 'status' => $run->status, 'expires_at' => $run->expires_at?->toIso8601String()];
    }

    /** @param callable(ExternalAgentContext, User, ExternalAgentRun|null): array<string, mixed> $do */
    private function answer(Request $request, bool $keyOnly, ?string $runRef, callable $do): JsonResponse
    {
        $context = $request->attributes->get(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY);
        if (! $context instanceof ExternalAgentContext) {
            return $this->error('external_agent_unauthorized', 'External Agent API key is required.', 401);
        }
        $verdict = $this->access->evaluateConnection($context->connection);
        if (! $verdict['allowed']) {
            return $this->error(DesktopManagerAccess::ERROR_CODE, 'Desktop Manager requires Manager or above for this account.', 403);
        }
        if (! $context->isDesktopManager()) {
            return $this->error('desktop_manager_required', 'Manager workflows require a Desktop Manager connection.', 403);
        }
        /** @var User $user */
        $user = $verdict['user'];
        try {
            if (! $this->runs->available()) {
                throw new AgentRunRefusal('agent_runs_unavailable');
            }
            if ($keyOnly && $context->run !== null) {
                throw new AgentRunRefusal('manager_key_required');
            }
            $run = $runRef === null ? null : $this->runs->find($context->connection, (int) $user->id, $runRef);
            if ($context->run !== null && $run?->id !== $context->run->id) {
                throw new AgentRunRefusal('run_not_found');
            }

            return response()->json($do($context, $user, $run))->header('Cache-Control', 'no-store');
        } catch (AgentRunRefusal $e) {
            return $this->error($e->reason, $e->getMessage(), $e->status, $e->details);
        }
    }

    /** @param array<string, mixed> $details */
    private function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message] + ($details !== [] ? ['details' => $details] : [])], $status)->header('Cache-Control', 'no-store');
    }
}
