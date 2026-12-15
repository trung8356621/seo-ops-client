<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Models\User;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Links an existing Google-registered User to an Owner team as Staff.
 *
 * Self-client model: users self-register via Google OAuth first (role=staff, parent_id=null).
 * Owners link those existing Users from "Members -> Create Member" without creating duplicate
 * auth accounts, without requiring passwords, and without overriding Owner/special/blocked states.
 */
final class MemberGmailLinkingService
{
    public const STATUS_EMPTY = 'empty';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_LINKABLE = 'linkable';

    public const STATUS_ALREADY_MEMBER = 'already_member';

    public const STATUS_IS_OWNER = 'is_owner';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_SPECIAL_ROLE = 'special_role';

    public function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Unlinked Google-registered emails available for quick selection.
     *
     * @return list<string>
     */
    public function unlinkedEmailsForSelect(int $limit = 100): array
    {
        return User::query()
            ->where(function ($query): void {
                $query->where('role', User::ROLE_STAFF)
                    ->orWhereNull('role')
                    ->orWhere('role', '');
            })
            ->where(function ($query): void {
                $query->whereNull('parent_id')
                    ->orWhere('parent_id', '<=', 0);
            })
            ->where(function ($query): void {
                $query->where('status', '!=', User::STATUS_BLOCK)
                    ->orWhereNull('status');
            })
            ->where(function ($query): void {
                $query->where('is_system', false)
                    ->orWhereNull('is_system');
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('email')
            ->filter(static fn (mixed $e): bool => is_string($e) && trim($e) !== '')
            ->values()
            ->all();
    }

    /**
     * Inspect an email address against Member linking business rules.
     *
     * @return array{
     *   status: string,
     *   can_link: bool,
     *   user: ?User,
     *   message: string
     * }
     */
    public function inspect(string $email, ?User $actor = null): array
    {
        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return [
                'status' => self::STATUS_EMPTY,
                'can_link' => false,
                'user' => null,
                'message' => '',
            ];
        }

        $user = User::query()
            ->withTrashed()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->first();

        if (! $user instanceof User || $user->trashed()) {
            return [
                'status' => self::STATUS_NOT_FOUND,
                'can_link' => false,
                'user' => null,
                'message' => __('Account not found. The user needs to sign in with Google first.'),
            ];
        }

        if ($user->isSystemUser()) {
            return [
                'status' => self::STATUS_SPECIAL_ROLE,
                'can_link' => false,
                'user' => $user,
                'message' => __('This account has a special role (:role) and cannot be downgraded.', ['role' => 'system']),
            ];
        }

        $role = (string) ($user->role ?? '');
        if ($user->isMainOwner()) {
            return [
                'status' => self::STATUS_IS_OWNER,
                'can_link' => false,
                'user' => $user,
                'message' => __('This Gmail belongs to the Main Owner. Main Owner permissions will be preserved.'),
            ];
        }

        if ($role === User::ROLE_OWNER) {
            return [
                'status' => self::STATUS_IS_OWNER,
                'can_link' => false,
                'user' => $user,
                'message' => __('This Gmail belongs to an Owner. Owner permissions will be preserved.'),
            ];
        }

        if (! in_array($role, [User::ROLE_STAFF, ''], true)) {
            return [
                'status' => self::STATUS_SPECIAL_ROLE,
                'can_link' => false,
                'user' => $user,
                'message' => __('This account has a special role (:role) and cannot be downgraded.', ['role' => $role]),
            ];
        }

        if ((string) ($user->status ?? '') === User::STATUS_BLOCK) {
            return [
                'status' => self::STATUS_BLOCKED,
                'can_link' => false,
                'user' => $user,
                'message' => __('This user is blocked and cannot be auto-activated.'),
            ];
        }

        if ((int) ($user->parent_id ?? 0) > 0) {
            return [
                'status' => self::STATUS_ALREADY_MEMBER,
                'can_link' => false,
                'user' => $user,
                'message' => __('This account is already a Member.'),
            ];
        }

        return [
            'status' => self::STATUS_LINKABLE,
            'can_link' => true,
            'user' => $user,
            'message' => __('Account found (:name), not yet a Member. Ready to link as Staff.', ['name' => $user->display_name]),
        ];
    }

    public function formatStatusHtml(string $email, ?User $actor = null): HtmlString
    {
        $result = $this->inspect($email, $actor);
        if ($result['status'] === self::STATUS_EMPTY) {
            return new HtmlString('');
        }

        $colorClass = match ($result['status']) {
            self::STATUS_LINKABLE => 'text-success-600 dark:text-success-400',
            self::STATUS_ALREADY_MEMBER, self::STATUS_IS_OWNER => 'text-warning-600 dark:text-warning-400',
            default => 'text-danger-600 dark:text-danger-400',
        };

        return new HtmlString(
            '<span class="text-sm font-medium '.$colorClass.'">'.e($result['message']).'</span>'
        );
    }

    /**
     * Link an existing Google-registered User to the acting Owner as Staff (default) or Owner.
     * Never creates or modifies Main Owner.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function linkExistingUser(string $email, ?User $actor, array $attributes = []): User
    {
        if (! $actor instanceof User || ! $actor->hasEffectiveOwnerPermissions()) {
            throw ValidationException::withMessages([
                'email' => __('Only an Owner with active permissions can link a Member.'),
            ]);
        }

        $inspection = $this->inspect($email, $actor);
        if (! $inspection['can_link'] || ! ($inspection['user'] instanceof User)) {
            throw ValidationException::withMessages([
                'email' => $inspection['message'] !== ''
                    ? $inspection['message']
                    : __('Account not found. The user needs to sign in with Google first.'),
            ]);
        }

        $requestedRole = (string) ($attributes['role'] ?? User::ROLE_STAFF);
        if (! in_array($requestedRole, [User::ROLE_STAFF, User::ROLE_OWNER], true)) {
            $requestedRole = User::ROLE_STAFF;
        }

        $targetParentId = null;
        if ($requestedRole === User::ROLE_STAFF) {
            $requestedParentId = isset($attributes['parent_id']) && $attributes['parent_id'] !== ''
                ? (int) $attributes['parent_id']
                : (int) $actor->id;

            $normalized = app(UserHierarchyService::class)->normalizeFormData(
                ['role' => User::ROLE_STAFF, 'parent_id' => $requestedParentId],
                $inspection['user'],
                $actor,
            );
            $targetParentId = (int) $normalized['parent_id'];
        }

        $user = $inspection['user'];
        $user->role = $requestedRole;
        $user->is_main_owner = false;
        $user->parent_id = $targetParentId;
        $user->manager_id = null;

        if ((string) $user->status === User::STATUS_PENDING) {
            $user->status = User::STATUS_NORMAL;
        }

        if (isset($attributes['name'])) {
            $name = trim((string) $attributes['name']);
            if ($name !== '') {
                $user->name = $name;
            }
        }

        // Preserve blocked guard and existing password/google_id/avatar.
        $user->save();

        return $user->fresh() ?? $user;
    }
}
