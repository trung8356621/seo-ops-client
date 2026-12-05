<?php

declare(strict_types=1);

use App\Api\ExternalAgent\ExternalAgentContextController;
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
