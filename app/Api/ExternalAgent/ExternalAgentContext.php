<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Models\ExternalAgentConnection;
use App\Models\ExternalAgentRun;

/**
 * Request-scoped External Agent auth context (set by AuthenticateExternalAgent).
 */
final class ExternalAgentContext
{
    public function __construct(
        public readonly ExternalAgentConnection $connection,
        public readonly ?int $requestedSiteId = null,
        /** Set when the caller used the short-lived token of a run instead of the key itself (P17). */
        public readonly ?ExternalAgentRun $run = null,
    ) {}

    public function connectionId(): int
    {
        return (int) $this->connection->id;
    }

    public function connectionName(): string
    {
        return (string) $this->connection->name;
    }

    public function accountOwnerId(): ?int
    {
        return $this->connection->account_owner_id;
    }

    public function scopedSiteId(): ?int
    {
        return $this->connection->site_id;
    }

    public function effectiveSiteId(): ?int
    {
        return $this->requestedSiteId ?? $this->connection->site_id;
    }

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        return $this->connection->scopeList();
    }

    public function hasScope(string $scope): bool
    {
        return $this->connection->hasScope($scope);
    }

    public function isReadOnly(): bool
    {
        return $this->connection->isReadOnly();
    }

    /**
     * Sites this request may touch: live account sites narrowed by the connection rule (include/exclude).
     *
     * @return list<int>
     */
    public function effectiveSiteIds(): array
    {
        return app(ExternalAgentResourceScope::class)->effectiveSiteIds($this->connection);
    }

    public function isDesktopManager(): bool
    {
        return $this->connection->isDesktopManager();
    }
}
