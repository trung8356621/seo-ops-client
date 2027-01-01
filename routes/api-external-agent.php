<?php

declare(strict_types=1);

use App\Api\ExternalAgent\AgentRunController;
use App\Api\ExternalAgent\ExternalAgentContextController;
use App\Api\ExternalAgent\ExternalAgentManagerController;
use App\Api\ExternalAgent\ExternalAgentMcpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| External Agent Inbound MCP API
|--------------------------------------------------------------------------
|
| Canonical prefix (registered in bootstrap/app.php):
|   /api/v1/external-agent/...
|
| Auth: external.agent.api (AuthenticateExternalAgent) — external_agent_connections only.
| Never accepts services.service_key, ServiceApiCredential, or Model Provider keys.
|
*/

Route::middleware(['external.agent.api', 'throttle:service-api'])
    ->group(function (): void {
        Route::get('mcp', [ExternalAgentMcpController::class, 'info'])
            ->name('api.v1.external-agent.mcp.info');

        Route::post('mcp', [ExternalAgentMcpController::class, 'handle'])
            ->name('api.v1.external-agent.mcp');

        /*
        | Native Manager API (read-only). Manager-or-above is re-verified on every request inside the
        | controller; site scope (include/exclude) is resolved per request. plans/validate never writes.
        */
        Route::prefix('manager')->group(function (): void {
            Route::get('session', [ExternalAgentManagerController::class, 'session'])
                ->name('api.v1.external-agent.manager.session');
            Route::get('metrics', [ExternalAgentManagerController::class, 'metrics'])
                ->name('api.v1.external-agent.manager.metrics');
            Route::get('operations', [ExternalAgentManagerController::class, 'operations'])
                ->name('api.v1.external-agent.manager.operations');
            Route::get('members', [ExternalAgentManagerController::class, 'members'])
                ->name('api.v1.external-agent.manager.members');
            Route::post('plans/validate', [ExternalAgentManagerController::class, 'validatePlan'])
                ->name('api.v1.external-agent.manager.plans.validate');
            // Manager business workflows (D-60): Desktop Manager connection, provider-bound, 404 when not installed.
            Route::match(['GET', 'POST'], 'workflows/{workflow}/{action}', [ExternalAgentManagerController::class, 'workflow'])
                ->where(['workflow' => '[a-z][a-z0-9-]*', 'action' => '[a-z][a-z0-9-]*'])
                ->name('api.v1.external-agent.manager.workflows');
            // Runs of the Desktop Agent (AG-02 P17): off unless external_agent.agent_runs.enabled.
            Route::prefix('runs')->name('api.v1.external-agent.manager.runs.')->where(['run' => 'ar_[a-z0-9]{26}', 'agentAction' => 'aa_[a-z0-9]{26}'])->group(function (): void {
                Route::post('/', [AgentRunController::class, 'register'])->name('register');
                Route::post('{run}/constraints', [AgentRunController::class, 'constraints'])->name('constraints');
                Route::post('{run}/close', [AgentRunController::class, 'close'])->name('close');
                Route::post('{run}/cancel', [AgentRunController::class, 'cancel'])->name('cancel');
                // The run proposes and asks; choosing, confirming and undoing need the Manager key (P17B).
                Route::post('{run}/actions', [AgentRunController::class, 'propose'])->name('actions');
                Route::get('{run}/actions/{agentAction}', [AgentRunController::class, 'show'])->name('actions.show');
                Route::post('{run}/actions/{agentAction}/select', [AgentRunController::class, 'select'])->name('actions.select');
                Route::post('{run}/actions/{agentAction}/confirm', [AgentRunController::class, 'confirm'])->name('actions.confirm');
                Route::post('{run}/actions/{agentAction}/undo', [AgentRunController::class, 'undo'])->name('actions.undo');
            });
        });
    });

/*
| Agent Context discovery (public documentation, no credential): manifest, whitelisted Markdown files and
| the ZIP snapshot, all built from resources/external-agent/. Paths resolve only against the package's
| file list; nothing else on disk is reachable.
*/
Route::middleware(['throttle:service-api'])
    ->prefix('context')
    ->group(function (): void {
        Route::get('/', [ExternalAgentContextController::class, 'manifest'])
            ->name('api.v1.external-agent.context');

        Route::get('package.zip', [ExternalAgentContextController::class, 'package'])
            ->name('api.v1.external-agent.context.package');

        Route::get('files/{path}', [ExternalAgentContextController::class, 'file'])
            ->where('path', '[A-Za-z0-9][A-Za-z0-9._/-]*\.md')
            ->name('api.v1.external-agent.context.file');
    });
