<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

use App\Api\ExternalAgent\ExternalAgentContext;

/**
 * Read-only contract for External Agent SEO Analysis MCP tools (scope seo:analysis:read):
 * - seo.site_list
 * - seo.data_read
 * - seo.context_prepare
 * - seo.dataset_export
 * - seo.dataset_read
 *
 * Implementations reuse the Internal Agent retrieval services (SEO Access resources, relationship
 * evidence, audit ranking, dataset export) and never mutate data or call an AI model.
 * Invalid arguments throw InvalidArgumentException; scope violations throw RuntimeException code 403.
 */
interface ExternalAgentSeoAnalysisProvider
{
    /** @return array<string, mixed> */
    public function listSites(ExternalAgentContext $context): array;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function readData(ExternalAgentContext $context, array $arguments): array;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function prepareContext(ExternalAgentContext $context, array $arguments): array;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function exportDataset(ExternalAgentContext $context, array $arguments): array;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function readDataset(ExternalAgentContext $context, array $arguments): array;
}
