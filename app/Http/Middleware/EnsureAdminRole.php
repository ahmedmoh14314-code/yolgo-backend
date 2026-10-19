<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\AdminUser;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-route admin role gate. Runs AFTER `auth:admin` (which resolves the
 * AdminUser), so the authenticated admin is available on the request.
 *
 * Usage: ->middleware('admin.role:super_admin')
 *        ->middleware('admin.role:super_admin,moderator')
 *
 * A denial throws AuthorizationException, which bootstrap/app.php already
 * renders as the `403 forbidden` error envelope — no new wiring needed.
 */
class EnsureAdminRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = $request->user();

        if (! $admin instanceof AdminUser || ! in_array($admin->role, $roles, true)) {
            throw new AuthorizationException('ليست لديك صلاحية لتنفيذ هذه العملية.');
        }

        return $next($request);
    }
}
