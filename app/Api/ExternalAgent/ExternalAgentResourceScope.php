<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Core\Sites\SiteAccess;
use App\Models\ExternalAgentConnection;

/**
 * Generic resource scope of a connection (resource type "site" today).
 *
 * effective = resources the account may access now  ∩  connection rule
 *   include + site_id   → {site_id}
 *   include, no site_id → every account site
 *   exclude             → every account site − excluded_site_ids (new sites join automatically)
 *
 * Computed per request from live data, so removing a site from the account (or the account from a user)
 * narrows keys that were already issued. A connection rule can only narrow, never widen, account access.
 */
final class ExternalAgentResourceScope
{
    public const RESOURCE_SITE = 'site';

    public function __construct(private readonly SiteAccess $siteAccess) {}

    /**
     * @return list<int>
     */
    public function effectiveSiteIds(ExternalAgentConnection $connection): array
    {
        $ownerId = (int) ($connection->account_owner_id ?? 0);
        if ($ownerId <= 0) {
            return [];
        }

        $ids = $this->siteAccess->accessibleSiteIds(fallbackOwnerId: $ownerId);

        if ($connection->isExcludeMode()) {
            $ids = array_values(array_diff($ids, $connection->excludedSiteIdList()));
        } elseif ($connection->site_id !== null && (int) $connection->site_id > 0) {
            $ids = in_array((int) $connection->site_id, $ids, true) ? [(int) $connection->site_id] : [];
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    public function allowsSite(ExternalAgentConnection $connection, int $siteId): bool
    {
        return $siteId > 0 && in_array($siteId, $this->effectiveSiteIds($connection), true);
    }

    /**
     * @return array{resource_type: string, mode: string, site_id: int|null, excluded_site_ids: list<int>, effective_site_ids: list<int>}
     */
    public function describe(ExternalAgentConnection $connection): array
    {
        return [
            'resource_type' => self::RESOURCE_SITE,
            'mode' => $connection->siteMode(),
            'site_id' => $connection->isExcludeMode() ? null : ($connection->site_id !== null ? (int) $connection->site_id : null),
            'excluded_site_ids' => $connection->excludedSiteIdList(),
            'effective_site_ids' => $this->effectiveSiteIds($connection),
        ];
    }
}
