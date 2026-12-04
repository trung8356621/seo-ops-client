<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

use App\Api\ExternalAgent\ExternalAgentContext;

/**
 * Contract for resolving the canonical Prompt MCP bundle (Outline -> Vocabulary -> Paid Writing)
 * from the active prompt/rules Single Source of Truth.
 */
interface ExternalAgentPromptMcpProvider
{
    /**
     * @return array<string, mixed>
     */
    public function getPromptBundle(ExternalAgentContext $context, ?string $contentType = null): array;
}
