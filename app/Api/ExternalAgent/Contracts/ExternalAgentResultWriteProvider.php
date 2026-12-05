<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

use App\Api\ExternalAgent\ExternalAgentContext;

/**
 * Contract for External Agent Result Write & Bulk Checkpoint Skip:
 * - article.result_write
 * - project.item_skip
 */
interface ExternalAgentResultWriteProvider
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function writeResult(ExternalAgentContext $context, array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function skipItem(ExternalAgentContext $context, array $payload): array;
}
