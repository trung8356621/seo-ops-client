<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

use App\Api\ExternalAgent\ExternalAgentContext;

/**
 * R-1 Unified Semantic Skill Routing (scope seo:analysis:read): `seo.intent_route`.
 *
 * Runs the Internal Agent's own Semantic Router, implicit skill and context preparation for one site
 * question and stops before any model: Routing -> Implicit Skill -> Context. Read-only; never calls an AI
 * model; never runs a confirmation-gated tool. Clients (e.g. the SEO-OPS Desktop Agent) call it before
 * they hand a turn to a native provider, so routing does not depend on the provider choosing a tool.
 * Invalid arguments throw InvalidArgumentException; scope violations throw RuntimeException code 403.
 */
interface ExternalAgentIntentRouteProvider
{
    /**
     * @param  array<string, mixed>  $arguments  question (required), site_id, history, include_evidence
     * @return array<string, mixed>
     */
    public function routeIntent(ExternalAgentContext $context, array $arguments): array;
}
