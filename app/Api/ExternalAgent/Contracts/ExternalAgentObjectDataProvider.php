<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

use App\Api\ExternalAgent\ExternalAgentContext;

/**
 * Read-only contract for External Agent Object Data MCP tools:
 * - project.object_info
 * - project.object_item
 * - article.single
 * - prompt.step_input
 */
interface ExternalAgentObjectDataProvider
{
    /**
     * @return array<string, mixed>
     */
    public function getObjectInfo(ExternalAgentContext $context, string $objectType, string $objectId): array;

    /**
     * @param  array{seek?: string|null, regenerate_existing?: bool, max_scan?: int|null}  $options
     * @return array<string, mixed>
     */
    public function getObjectItem(ExternalAgentContext $context, string $objectType, string $objectId, int $index, array $options = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getSingleArticle(ExternalAgentContext $context, int $articleId): array;

    /**
     * prompt.step_input — canonical placeholder values and dry-compiled prompt for one generation step.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function getStepInput(ExternalAgentContext $context, array $arguments): array;
}
