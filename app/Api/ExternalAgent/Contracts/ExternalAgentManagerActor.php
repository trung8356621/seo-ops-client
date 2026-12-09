<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent\Contracts;

/**
 * Verified principal for a Native Manager workflow call: the connection user after the per-request
 * Manager-or-above check, plus the effective website scope (include/exclude already applied).
 */
final class ExternalAgentManagerActor
{
    /**
     * @param  list<int>  $siteIds
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $connectionId,
        public readonly array $siteIds,
        public readonly ?string $seoRole = null,
        public readonly ?int $accountOwnerId = null,
    ) {}
}
