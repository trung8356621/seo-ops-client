<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * Product data for the Native Manager API (read-only aggregates and plan target checks), bound by the SEO addon.
 * Core stays product-neutral: when no provider is bound the Manager API reports the data as unavailable.
 */
interface ExternalAgentManagerDataProvider
{
    /**
     * Read-only aggregate metrics for one site in one data language.
     *
     * @return array{data: array<string, mixed>, availability: array<string, array{status: string, reason?: string}>}
     */
    public function metrics(int $siteId, ?string $dataLanguage): array;

    /**
     * Checks that typed targets (e.g. article:12, keyword:5) exist and belong to the site. Never writes.
     *
     * @param  list<array{type: string, id: string}>  $targets
     * @return array<string, array{status: string, reason?: string}> keyed by "<type>:<id>"; status = ok|missing|outside_site|unchecked
     */
    public function checkTargets(int $siteId, array $targets): array;
}
