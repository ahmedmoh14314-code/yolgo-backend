<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminsController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriversController;
use App\Http\Controllers\Admin\ModerationCasesController;
use App\Http\Controllers\Admin\TripsController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\UserSuspensionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin API Routes
|--------------------------------------------------------------------------
|
| Mounted at /v1/admin (registered in bootstrap/app.php via the `then:`
| closure), physically separate from the mobile routes in api.php. The
| authenticated routes sit behind the dedicated `admin` Sanctum guard + the
| `admin` rate limiter; an ordinary mobile User token can never satisfy
| auth:admin.
|
| Phase 1: admin auth (login/logout) + /me + dashboard counts. User/trip
| management, moderation actions, reports and audit endpoints land in the
| later phases (see the admin-panel plan).
|
*/

// Public admin login — NO token required, so it MUST stay OUTSIDE the
// auth:admin group. Tight `admin-auth` limiter blunts credential stuffing.
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:admin-auth');

// --- two-factor (2fa): login challenge ---
// Completes a 2FA login. Uses the short-lived `2fa-challenge` token from
// /auth/login (abilities:2fa-challenge — useless on real admin routes), under
// the tight admin-auth limiter. Outside the main admin group (different ability).
Route::middleware(['auth:admin', 'abilities:2fa-challenge', 'throttle:admin-auth'])
    ->post('/auth/2fa/challenge', [TwoFactorController::class, 'challenge']);

// Authenticated admin surface. `auth:admin` resolves an AdminUser token;
// `abilities:admin` additionally requires the token to carry the `admin`
// ability (defence in depth — a future admin token issued without it can't
// reach these routes).
Route::middleware(['auth:admin', 'abilities:admin', 'throttle:admin'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // --- two-factor (2fa): enrolment + recovery ---
    // Self-service enrol/confirm/disable run as the authenticated admin. Reset is
    // a super_admin recovery action for a locked-out admin (lost device).
    Route::post('/auth/2fa/setup', [TwoFactorController::class, 'setup']);
    Route::post('/auth/2fa/confirm', [TwoFactorController::class, 'confirm']);
    Route::post('/auth/2fa/disable', [TwoFactorController::class, 'disable']);
    Route::post('/2fa/reset/{id}', [TwoFactorController::class, 'reset'])
        ->middleware('admin.role:super_admin')->where('id', '[0-9]+');

    // Phase 2 Slice 1A — read-only user browsing.
    Route::get('/users', [UsersController::class, 'index']);
    Route::get('/users/{id}', [UsersController::class, 'show'])->where('id', '[0-9]+');

    // Phase 3 — enforcement: suspend / unsuspend a mobile user.
    Route::post('/users/{id}/suspend', [UserSuspensionController::class, 'suspend'])->where('id', '[0-9]+');
    Route::post('/users/{id}/unsuspend', [UserSuspensionController::class, 'unsuspend'])->where('id', '[0-9]+');

    // Phase 2 Drivers slice — read-only, driver-scoped view of users.
    Route::get('/drivers', [DriversController::class, 'index']);
    Route::get('/drivers/{id}', [DriversController::class, 'show'])->where('id', '[0-9]+');

    // Phase 2 Trips slice — read-only trip browsing + investigation detail.
    Route::get('/trips', [TripsController::class, 'index']);
    Route::get('/trips/{id}', [TripsController::class, 'show'])->where('id', '[0-9]+');

    // Phase 3 reports workflow (Slice 1) — moderation cases: the moderator work
    // queue. Read the queue + OPEN a case (intake). Triage/resolve + linking
    // external reports land in later slices.
    Route::get('/cases', [ModerationCasesController::class, 'index']);
    Route::post('/cases', [ModerationCasesController::class, 'store']);
    Route::get('/cases/{id}', [ModerationCasesController::class, 'show'])->where('id', '[0-9]+');

    // Slice 2 — perform a moderation action from within a case (reuses the
    // existing SuspendUserService; the action is linked to the case).
    Route::post('/cases/{id}/suspend-subject', [ModerationCasesController::class, 'suspendSubject'])->where('id', '[0-9]+');
    Route::post('/cases/{id}/cancel-trip', [ModerationCasesController::class, 'cancelTripSubject'])->where('id', '[0-9]+');
    Route::post('/cases/{id}/resolve', [ModerationCasesController::class, 'resolveCase'])->where('id', '[0-9]+');
    Route::post('/cases/{id}/dismiss', [ModerationCasesController::class, 'dismissCase'])->where('id', '[0-9]+');

    // A1 — start reviewing: move an open case to `investigating`.
    Route::post('/cases/{id}/investigate', [ModerationCasesController::class, 'investigate'])->where('id', '[0-9]+');

    // A2 — add an internal note to a case.
    Route::post('/cases/{id}/notes', [ModerationCasesController::class, 'storeNote'])->where('id', '[0-9]+');

    // A5 — assign / unassign a case to an admin.
    Route::post('/cases/{id}/assign', [ModerationCasesController::class, 'assign'])->where('id', '[0-9]+');
    Route::post('/cases/{id}/unassign', [ModerationCasesController::class, 'unassign'])->where('id', '[0-9]+');

    // --- admins (super_admin) ---
    // Admin-account management: list / create / role+active update / force
    // logout. super_admin-only — a moderator hitting any of these gets 403.
    Route::middleware('admin.role:super_admin')->group(function () {
        Route::get('/admins', [AdminsController::class, 'index']);
        Route::post('/admins', [AdminsController::class, 'store']);
        Route::patch('/admins/{id}', [AdminsController::class, 'update'])->where('id', '[0-9]+');
        Route::post('/admins/{id}/force-logout', [AdminsController::class, 'forceLogout'])->where('id', '[0-9]+');
    });

    // --- audit ---
    // Read-only admin audit trail. Both roles may read it; AdminAuditQueryService
    // scopes a moderator to their OWN rows (a super_admin sees everyone's).
    Route::get('/audit', [AuditController::class, 'index']);
});
