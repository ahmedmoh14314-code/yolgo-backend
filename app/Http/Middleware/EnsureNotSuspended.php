<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\AccountSuspendedException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-route backstop for suspended users. Runs AFTER `auth:sanctum` (so the
 * mobile User is resolved) and blocks WRITE/action routes with a
 * `403 account_suspended` envelope.
 *
 * Defence-in-depth: suspending a user already revokes all their tokens (live
 * sessions die immediately) and login is blocked, so a suspended user normally
 * cannot reach any authenticated route at all. This middleware authoritatively
 * blocks the in-flight window / any surviving token, and only on the write
 * routes it is attached to — authenticated reads are intentionally left open.
 *
 * No-op for every non-suspended user (the vast majority), so it cannot change
 * existing behaviour.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            throw new AccountSuspendedException;
        }

        return $next($request);
    }
}
