<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks Google self-registered / pending users from business routes and APIs
 * until an Owner links them as a Member.
 */
final class EnsureActiveMemberAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ((string) ($user->status ?? '') === User::STATUS_BLOCK) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => __('This account has been blocked.'),
                ], 403);
            }

            abort(403, __('This account has been blocked.'));
        }

        if ($user->isPendingAccess()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => __('Account registered. Please wait for Owner to grant access.'),
                ], 403);
            }

            if (! $request->routeIs('account.pending', 'logout')) {
                return redirect()->route('account.pending');
            }
        }

        return $next($request);
    }
}
