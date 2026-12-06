<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Core\Sites\SiteAccess;
use App\Models\ExternalAgentConnection;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Lifecycle manager for External Agent inbound MCP connections.
 * Never persists plaintext API keys and never logs raw keys or hashes.
 */
final class ExternalAgentConnectionManager
{
    public function __construct(
        private readonly ExternalAgentKeyGenerator $generator,
        private readonly SiteAccess $siteAccess,
    ) {}

    /**
     * @param  list<string>|string|null  $scopes
     * @return array{connection: ExternalAgentConnection, raw_key: string}
     */
    public function create(
        string $name,
        mixed $scopes = null,
        ?int $userId = null,
        ?int $accountOwnerId = null,
        ?int $siteId = null,
        bool $active = true,
    ): array {
        $name = $this->validateName($name);
        $normalizedScopes = ExternalAgentScopeCatalog::normalize($scopes);
        if ($normalizedScopes === []) {
            throw new InvalidArgumentException('At least one permission scope is required.');
        }

        $resolvedOwnerId = $this->resolveAccountOwnerId($userId, $accountOwnerId);
        $this->assertSiteAllowedForOwner($siteId, $resolvedOwnerId);

        $material = $this->generator->generate();

        $connection = new ExternalAgentConnection([
            'user_id' => $userId,
            'account_owner_id' => $resolvedOwnerId,
            'site_id' => $siteId !== null && $siteId > 0 ? $siteId : null,
            'name' => $name,
            'key_prefix' => $material['key_prefix'],
            'key_hash' => $material['key_hash'],
            'scopes' => $normalizedScopes,
            'status' => $active ? ExternalAgentConnection::STATUS_ACTIVE : ExternalAgentConnection::STATUS_INACTIVE,
            'key_revoked_at' => null,
            'created_by' => $userId,
        ]);
        $connection->save();

        return [
            'connection' => $connection->fresh() ?? $connection,
            'raw_key' => $material['raw_key'],
        ];
    }

    /**
     * @param  list<string>|string|null  $scopes
     */
    public function updateSettings(
        ExternalAgentConnection $connection,
        string $name,
        mixed $scopes,
        ?int $siteId,
        bool $active,
    ): ExternalAgentConnection {
        $name = $this->validateName($name);
        $normalizedScopes = ExternalAgentScopeCatalog::normalize($scopes);
        if ($normalizedScopes === []) {
            throw new InvalidArgumentException('At least one permission scope is required.');
        }

        $ownerId = $connection->account_owner_id !== null && $connection->account_owner_id > 0
            ? (int) $connection->account_owner_id
            : $this->resolveAccountOwnerId($connection->user_id, null);

        $this->assertSiteAllowedForOwner($siteId, $ownerId);

        $connection->forceFill([
            'name' => $name,
            'scopes' => $normalizedScopes,
            'site_id' => $siteId !== null && $siteId > 0 ? $siteId : null,
            'status' => $active ? ExternalAgentConnection::STATUS_ACTIVE : ExternalAgentConnection::STATUS_INACTIVE,
        ])->save();

        return $connection->fresh() ?? $connection;
    }

    /**
     * Issue a new API key for the connection, immediately invalidating any previous key.
     *
     * @return array{connection: ExternalAgentConnection, raw_key: string}
     */
    public function rotateKey(ExternalAgentConnection $connection): array
    {
        return DB::transaction(function () use ($connection): array {
            $material = $this->generator->generate();

            $connection->forceFill([
                'key_prefix' => $material['key_prefix'],
                'key_hash' => $material['key_hash'],
                'key_revoked_at' => null,
            ])->save();

            return [
                'connection' => $connection->fresh() ?? $connection,
                'raw_key' => $material['raw_key'],
            ];
        });
    }

    /**
     * Creates a Native Desktop Manager connection: read-only scopes only, Manager-or-above user,
     * and a site rule (include one site / all, or exclude a list). The raw key is returned once.
     *
     * @param  list<int>  $excludedSiteIds
     * @return array{connection: ExternalAgentConnection, raw_key: string}
     */
    public function createDesktopManager(
        string $name,
        int $userId,
        string $siteMode = ExternalAgentConnection::SITE_MODE_EXCLUDE,
        array $excludedSiteIds = [],
        ?int $siteId = null,
    ): array {
        $user = User::query()->find($userId);
        $ownerId = $user instanceof User ? $user->accountOwnerId() : null;
        $verdict = app(DesktopManagerAccess::class)->evaluate($user, $ownerId);
        if (! $verdict['allowed']) {
            throw new InvalidArgumentException('Desktop Manager connections require a Manager-or-above user ('.$verdict['reason'].').');
        }

        $scopes = [ExternalAgentScopeCatalog::SCOPE_SEO_ANALYSIS_READ];
        [$siteMode, $siteId, $excluded] = $this->normalizeSiteRule($siteMode, $siteId, $excludedSiteIds, (int) $ownerId);

        return DB::transaction(function () use ($name, $scopes, $userId, $ownerId, $siteId, $siteMode, $excluded): array {
            $created = $this->create(name: $name, scopes: $scopes, userId: $userId, accountOwnerId: (int) $ownerId, siteId: $siteId);
            $connection = $created['connection'];
            $connection->forceFill([
                'audience' => ExternalAgentConnection::AUDIENCE_DESKTOP_MANAGER,
                'site_mode' => $siteMode,
                'excluded_site_ids' => $excluded,
            ])->save();

            return ['connection' => $connection->fresh() ?? $connection, 'raw_key' => $created['raw_key']];
        });
    }

    /**
     * Changes the site rule of an existing connection. Never widens silently: switching an include-one-site
     * key to exclude mode (which grants every other account site) requires $allowWiden = true.
     *
     * @param  list<int>  $excludedSiteIds
     */
    public function updateSiteRule(
        ExternalAgentConnection $connection,
        string $siteMode,
        array $excludedSiteIds = [],
        ?int $siteId = null,
        bool $allowWiden = false,
    ): ExternalAgentConnection {
        $ownerId = (int) ($connection->account_owner_id ?? 0);
        [$siteMode, $siteId, $excluded] = $this->normalizeSiteRule($siteMode, $siteId, $excludedSiteIds, $ownerId);

        $scope = app(ExternalAgentResourceScope::class);
        $before = $scope->effectiveSiteIds($connection);
        $probe = clone $connection;
        $probe->forceFill(['site_mode' => $siteMode, 'site_id' => $siteId, 'excluded_site_ids' => $excluded]);
        $after = $scope->effectiveSiteIds($probe);
        if (! $allowWiden && array_diff($after, $before) !== []) {
            throw new InvalidArgumentException('This change would widen the connection scope; confirm explicitly to proceed.');
        }

        $connection->forceFill(['site_mode' => $siteMode, 'site_id' => $siteId, 'excluded_site_ids' => $excluded])->save();

        return $connection->fresh() ?? $connection;
    }

    /**
     * @param  list<int>  $excludedSiteIds
     * @return array{0: string, 1: int|null, 2: list<int>}
     */
    private function normalizeSiteRule(string $siteMode, ?int $siteId, array $excludedSiteIds, int $ownerId): array
    {
        $siteMode = strtolower(trim($siteMode));
        if (! in_array($siteMode, [ExternalAgentConnection::SITE_MODE_INCLUDE, ExternalAgentConnection::SITE_MODE_EXCLUDE], true)) {
            throw new InvalidArgumentException('site_mode must be include or exclude.');
        }

        if ($siteMode === ExternalAgentConnection::SITE_MODE_INCLUDE) {
            $this->assertSiteAllowedForOwner($siteId, $ownerId);

            return [$siteMode, $siteId !== null && $siteId > 0 ? $siteId : null, []];
        }

        $excluded = [];
        foreach ($excludedSiteIds as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $this->assertSiteAllowedForOwner($id, $ownerId);
            $excluded[] = $id;
        }
        $excluded = array_values(array_unique($excluded));
        sort($excluded);

        return [$siteMode, null, $excluded];
    }

    public function revokeKey(ExternalAgentConnection $connection): ExternalAgentConnection
    {
        if ($connection->key_revoked_at === null) {
            $connection->forceFill([
                'key_revoked_at' => now(),
            ])->save();
        }

        return $connection->fresh() ?? $connection;
    }

    public function setActive(ExternalAgentConnection $connection, bool $active): ExternalAgentConnection
    {
        $connection->forceFill([
            'status' => $active ? ExternalAgentConnection::STATUS_ACTIVE : ExternalAgentConnection::STATUS_INACTIVE,
        ])->save();

        return $connection->fresh() ?? $connection;
    }

    public function mcpServerUrl(): string
    {
        return rtrim((string) config('app.url', ''), '/').'/api/v1/external-agent/mcp';
    }

    /** Public Agent Context discovery URL (manifest of the guide package; no credential). */
    public function agentContextUrl(): string
    {
        return rtrim((string) config('app.url', ''), '/').'/api/v1/external-agent/context';
    }

    private function validateName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Connection name is required (max 120 characters).');
        }

        return $name;
    }

    private function resolveAccountOwnerId(?int $userId, ?int $accountOwnerId): ?int
    {
        if ($accountOwnerId !== null && $accountOwnerId > 0) {
            return $accountOwnerId;
        }

        if ($userId !== null && $userId > 0) {
            try {
                $user = User::query()->find($userId);
                if ($user instanceof User) {
                    $resolved = $this->siteAccess->accountSiteOwnerId($user);

                    return $resolved > 0 ? $resolved : $userId;
                }
            } catch (\Throwable) {
            }

            return $userId;
        }

        return null;
    }

    private function assertSiteAllowedForOwner(?int $siteId, ?int $ownerId): void
    {
        if ($siteId === null || $siteId <= 0) {
            return;
        }

        if (! Schema::connection((new Site)->getConnectionName() ?? config('database.core_connection', 'mysql'))
            ->hasTable('sites')) {
            return;
        }

        $site = Site::query()->find($siteId);
        if (! $site instanceof Site) {
            throw new InvalidArgumentException('Selected site was not found.');
        }

        if ($ownerId !== null && $ownerId > 0 && ! $this->siteAccess->canAccessSite($siteId, fallbackOwnerId: $ownerId)) {
            throw new InvalidArgumentException('Selected site is outside the account scope.');
        }
    }
}
