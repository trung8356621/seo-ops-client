<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Middleware;

use App\Api\ExternalAgent\ExternalAgentContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Require one or more scopes on the authenticated External Agent connection.
 * Route usage: external.agent.scope:prompt:read
 */
final class RequireExternalAgentScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $context = $request->attributes->get(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY);
        if (! $context instanceof ExternalAgentContext) {
            $context = app()->bound(ExternalAgentContext::class)
                ? app(ExternalAgentContext::class)
                : null;
        }

        if (! $context instanceof ExternalAgentContext) {
            return response()->json([
                'error' => [
                    'code' => 'external_agent_unauthorized',
                    'message' => 'External Agent authentication required.',
                ],
            ], 401)->header('Cache-Control', 'no-store');
        }

        foreach ($scopes as $scope) {
            $scope = trim($scope);
            if ($scope === '') {
                continue;
            }
            if (! $context->hasScope($scope)) {
                return response()->json([
                    'error' => [
                        'code' => 'external_agent_scope_denied',
                        'message' => 'External Agent connection lacks required permission scope.',
                    ],
                ], 403)->header('Cache-Control', 'no-store');
            }
        }

        return $next($request);
    }
}
