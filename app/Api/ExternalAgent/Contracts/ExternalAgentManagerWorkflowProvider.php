<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * Product business workflows for the Native Manager API (/manager/workflows/{workflow}/{action}), bound by an addon.
 * Core authenticates, re-verifies Manager-or-above, requires a Desktop Manager connection and resolves the website
 * scope; the provider owns the business rules and must re-check every website against $actor->siteIds.
 * When nothing is bound, the endpoint answers 404 workflow_unavailable.
 */
interface ExternalAgentManagerWorkflowProvider
{
    /** @return list<string> workflow names this provider serves */
    public function workflows(): array;

    /**
     * @param  array<string, mixed>  $input  query (GET) or JSON body (POST)
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(string $workflow, string $action, string $method, array $input, ExternalAgentManagerActor $actor): array;
}
