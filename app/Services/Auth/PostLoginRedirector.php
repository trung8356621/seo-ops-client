<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;

/**
 * Canonical post-login destination — no intended URL / hash preservation.
 */
final class PostLoginRedirector
{
    public function urlFor(?User $user): string
    {
        if (! $user instanceof User) {
            return route('login');
        }

        if ($user->isPendingAccess()) {
            return route('account.pending');
        }

        if ($user->hasEffectiveOwnerPermissions() || (string) $user->role === User::ROLE_ADMIN) {
            return url('/admin');
        }

        return url('/workspace');
    }
}
