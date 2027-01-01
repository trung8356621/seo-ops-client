<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Middleware;

use App\Api\ExternalAgent\AgentRunRefusal;
use App\Api\ExternalAgent\AgentRunRegistry;
use App\Api\ExternalAgent\DesktopManagerAccess;
use App\Api\ExternalAgent\ExternalAgentContext;
use App\Api\ExternalAgent\ExternalAgentKeyResolver;
use App\Core\Sites\SiteAccess;
use App\Models\ExternalAgentConnection;
use App\Models\Site;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates inbound External Agent MCP requests.
 * Accepts ext_agent_* keys ONLY — never accepts OPS Server Key (services.service_key),
 * Service API keys (svc_live_* / svc_gate_*), or Model Provider keys.
 * The token of an Agent run (ext_run_*) stands for the key that registered the run: the key, the Manager role and the
 * websites are checked as for the key itself, and it opens only the routes in RUN_ROUTES.
 */
final class AuthenticateExternalAgent
{
    public const REQUEST_CONTEXT_KEY = 'external_agent_context';

    private const RUN_ROUTES = ['workflows', 'runs.constraints', 'runs.close', 'runs.cancel', 'runs.actions', 'runs.actions.show'];

    public function __construct(
        private readonly ExternalAgentKeyResolver $resolver,
        private readonly SiteAccess $siteAccess,
        private readonly DesktopManagerAccess $managerAccess,
        private readonly AgentRunRegistry $runs,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->extractBearerToken($request);
        if ($token === null) {
            return $this->error('external_agent_unauthorized', 'External Agent API key is required.', 401);
        }

        $run = null;
        if (str_starts_with($token, AgentRunRegistry::TOKEN_SCHEME)) {
            try {
                $run = $this->runs->resolve($token);
            } catch (AgentRunRefusal $e) {
                return $this->error($e->reason, $e->getMessage(), $e->status);
            }
            $route = (string) $request->route()?->getName();
            if (! in_array($route, array_map(static fn (string $r): string => 'api.v1.external-agent.manager.'.$r, self::RUN_ROUTES), true)
                || ($request->route('run') !== null && $request->route('run') !== $run->run_ref)) {
                return $this->error('run_action_not_allowed', 'Mã của lượt chạy không dùng được ở đây.', 403);
            }
        }

        $connection = $run !== null ? ExternalAgentConnection::query()->find($run->connection_id) : $this->resolver->resolve($token);
        if (! $connection instanceof ExternalAgentConnection) {
            return $this->error('external_agent_unauthorized', 'Invalid External Agent API key.', 401);
        }

        if ($connection->isKeyRevoked()) {
            return $this->error('external_agent_unauthorized', 'External Agent API key has been revoked.', 401);
        }

        if (! $connection->isActive()) {
            return $this->error('external_agent_disabled', 'External Agent connection is disabled.', 403);
        }

        // Desktop Manager keys: Manager-or-above is re-checked on every request (role/account/block changes
        // apply to keys already issued). External-audience keys keep their original behaviour.
        if ($connection->isDesktopManager()) {
            $verdict = $this->managerAccess->evaluateConnection($connection);
            if (! $verdict['allowed'] || ($run !== null && (int) $verdict['user']->id !== $run->actor_user_id)) {
                return $this->error(DesktopManagerAccess::ERROR_CODE, 'Desktop Manager requires Manager or above for this account.', 403);
            }
        } elseif ($run !== null) {
            return $this->error('desktop_manager_required', 'Manager workflows require a Desktop Manager connection.', 403);
        }

        $requestedSiteId = $this->extractRequestedSiteId($request);
        if ($requestedSiteId !== null) {
            if (! $connection->allowsSite($requestedSiteId)) {
                return $this->error('external_agent_site_scope_denied', 'Requested site is outside this connection scope.', 403);
            }

            $ownerId = $connection->account_owner_id;
            if ($ownerId !== null && $ownerId > 0 && $this->sitesTableExists()) {
                if (! $this->siteAccess->canAccessSite($requestedSiteId, fallbackOwnerId: (int) $ownerId)) {
                    return $this->error('external_agent_site_scope_denied', 'Requested site is outside the account scope.', 403);
                }
            }
        }

        $context = new ExternalAgentContext($connection, $requestedSiteId, $run);
        $request->attributes->set(self::REQUEST_CONTEXT_KEY, $context);
        app()->instance(ExternalAgentContext::class, $context);

        $this->touchLastConnected($connection);

        return $next($request);
    }

    private function extractBearerToken(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');
        if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m) !== 1) {
            return null;
        }

        $token = trim((string) $m[1]);

        return $token !== '' ? $token : null;
    }

    private function extractRequestedSiteId(Request $request): ?int
    {
        $raw = $request->header('X-Site-Ref')
            ?? $request->header('X-Site-Id')
            ?? $request->input('site_id')
            ?? $request->input('params.arguments.site_id');

        if ($raw === null || $raw === '') {
            return null;
        }

        $value = trim((string) $raw);
        if (preg_match('/^site:(\d+)$/i', $value, $m) === 1) {
            return max(1, (int) $m[1]);
        }
        if (ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    private function sitesTableExists(): bool
    {
        try {
            return Schema::connection((new Site)->getConnectionName() ?? config('database.core_connection', 'mysql'))
                ->hasTable('sites');
        } catch (\Throwable) {
            return false;
        }
    }

    private function touchLastConnected(ExternalAgentConnection $connection): void
    {
        try {
            $connection->forceFill(['last_connected_at' => now()])->saveQuietly();
        } catch (\Throwable) {
        }
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status)->header('Cache-Control', 'no-store');
    }
}
