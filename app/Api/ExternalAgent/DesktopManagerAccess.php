<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Core\Permissions\SeoRoleAssignment;
use App\Models\ExternalAgentConnection;
use App\Models\User;

/**
 * Manager-or-above check for the Native Desktop Manager, evaluated on every request (never cached),
 * so demoting a user, blocking them or moving them to another account takes effect on keys already issued.
 *
 * Manager-or-above = account Owner, or Staff of that account holding the SEO "manager" rank.
 * Planner / content_manager staff, admins outside the account and system users are refused.
 * Web permissions of Staff are not touched: this only gates the Desktop Manager surface.
 */
final class DesktopManagerAccess
{
    public const ERROR_CODE = 'manager_required';

    public function __construct(private readonly SeoRoleAssignment $roles) {}

    /**
     * @return array{allowed: bool, reason: string|null, user: User|null, seo_role: string|null}
     */
    public function evaluateConnection(ExternalAgentConnection $connection): array
    {
        $userId = (int) ($connection->user_id ?? 0);
        $user = $userId > 0 ? User::query()->find($userId) : null;

        return $this->evaluate($user, $connection->account_owner_id !== null ? (int) $connection->account_owner_id : null);
    }

    /**
     * @return array{allowed: bool, reason: string|null, user: User|null, seo_role: string|null}
     */
    public function evaluate(?User $user, ?int $accountOwnerId): array
    {
        $deny = static fn (string $reason, ?User $u = null): array => ['allowed' => false, 'reason' => $reason, 'user' => $u, 'seo_role' => null];

        if (! $user instanceof User) {
            return $deny('user_missing');
        }
        if ($user->isSystemUser()) {
            return $deny('system_user', $user);
        }
        if ((string) ($user->status ?? '') === User::STATUS_BLOCK) {
            return $deny('user_blocked', $user);
        }
        if ($accountOwnerId === null || $accountOwnerId <= 0 || $user->accountOwnerId() !== $accountOwnerId) {
            return $deny('account_mismatch', $user);
        }

        if ($user->isOwner()) {
            return ['allowed' => true, 'reason' => null, 'user' => $user, 'seo_role' => User::SEO_ROLE_MANAGER];
        }

        if ($user->isStaff() && (int) $user->parent_id > 0) {
            $rank = null;
            try {
                $rank = $this->roles->resolveShortRank($user);
            } catch (\Throwable) {
                $rank = null;
            }
            if ($rank === User::SEO_ROLE_MANAGER) {
                return ['allowed' => true, 'reason' => null, 'user' => $user, 'seo_role' => $rank];
            }

            return ['allowed' => false, 'reason' => 'seo_rank_below_manager', 'user' => $user, 'seo_role' => $rank];
        }

        return $deny('role_not_manager', $user);
    }
}
