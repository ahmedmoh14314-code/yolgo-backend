<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\OtpController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactFormController;
use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\Driver\DriverProfileController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Public\PublicDriverController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SeatRequestController;
use App\Http\Controllers\TripBrowseController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| All routes in this file are served under the /v1/ prefix (configured in
| bootstrap/app.php via apiPrefix: 'v1'). The versioned prefix is part of
| the project's API contract — see .claude/rules/api-contract.md.
|
*/

Route::get('/health', [HealthController::class, 'show']);

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');

    // Google Sign-In — unauthenticated; verifies a Google ID token server-side
    // and returns the same auth response as login/register.
    Route::post('/google', [AuthController::class, 'google'])->middleware('throttle:auth');

    // Password reset — code-based (6 digits by email). Throttled same
    // as auth to block brute-force + email-bombing attempts.
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])
        ->middleware('throttle:auth');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:auth');

    Route::middleware(['auth:sanctum', 'throttle:authenticated'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        // PATCH /me can also change the email (delegated to the same service
        // as /me/email). The throttle only bites on an actual email change —
        // name/phone edits stay unthrottled — see the profile-email-change
        // limiter in AppServiceProvider.
        Route::patch('/me', [AuthController::class, 'updateMe'])
            ->middleware(['throttle:profile-email-change', 'not.suspended']);

        // Runtime rider <-> driver switch. Returns the updated user (same
        // shape as /me) so the client re-routes off the fresh account_type
        // + driver_onboarding_step + can_publish.
        Route::patch('/me/account-type', [AuthController::class, 'switchAccountType'])
            ->middleware('not.suspended');

        // Authenticated change-password — verifies current password first.
        // Throttled to block brute-forcing the current password.
        Route::post('/change-password', [PasswordResetController::class, 'change'])
            ->middleware('throttle:auth');

        Route::post('/send-email-verification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:email-verification-send');

        // Pre-verification email change. Throttled to the same bucket as
        // the verification-send because it *does* trigger a send on the
        // new address as a side effect.
        Route::patch('/me/email', [AuthController::class, 'changeEmail'])
            ->middleware(['throttle:email-verification-send', 'not.suspended']);

        // OTP — send issues a fresh code, verify consumes it. Both require
        // auth:sanctum (so $request->user() is resolved before the throttle
        // limiter reads $user->phone). send-otp also needs the idempotency
        // middleware because mobile clients will retry on flaky networks.
        Route::post('/send-otp', [OtpController::class, 'send'])
            ->middleware(['throttle:otp-send', 'idempotency']);

        Route::post('/verify-otp', [OtpController::class, 'verify'])
            ->middleware('throttle:otp-verify');
    });

});

// Public trip browsing (no auth — guest access per product spec).
Route::get('/trips', [TripBrowseController::class, 'index']);
Route::get('/trips/{id}', [TripBrowseController::class, 'show'])->where('id', '[0-9]+');

// Authenticated trip + seat-request actions.
Route::middleware(['auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::post('/trips', [TripController::class, 'store'])
        ->middleware(['idempotency', 'not.suspended']);

    // Safety — file a report against a user or a trip. Feeds the moderation
    // queue (auto-attaches to a live case for the same subject+category, else
    // opens one). Tight `report` limiter blunts report-spam; suspended → blocked.
    Route::post('/reports', [ReportController::class, 'store'])
        ->middleware(['throttle:report', 'not.suspended']);

    Route::get('/seat-requests', [SeatRequestController::class, 'myIndex']);
    Route::post('/seat-requests', [SeatRequestController::class, 'store'])
        ->middleware(['idempotency', 'not.suspended']);
    Route::post('/seat-requests/{id}/accept', [SeatRequestController::class, 'accept'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);
    Route::post('/seat-requests/{id}/reject', [SeatRequestController::class, 'reject'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);
    Route::post('/seat-requests/{id}/cancel', [SeatRequestController::class, 'cancel'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);

    Route::post('/trips/{id}/cancel', [TripController::class, 'cancel'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);
    Route::post('/trips/{id}/start', [TripController::class, 'start'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);
    Route::post('/trips/{id}/complete', [TripController::class, 'complete'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);
    Route::patch('/trips/{id}', [TripController::class, 'update'])
        ->where('id', '[0-9]+')->middleware(['idempotency:optional', 'not.suspended']);

    // Driver read endpoints.
    Route::get('/driver/trips', [TripController::class, 'driverTrips']);
    Route::get('/trips/{id}/seat-requests', [TripController::class, 'tripSeatRequests'])
        ->where('id', '[0-9]+');

    // Contact unlock + messaging (only for accepted booking participants).
    Route::get('/seat-requests/{id}/contact', [ContactController::class, 'show'])
        ->where('id', '[0-9]+');
    Route::get('/seat-requests/{id}/messages', [MessageController::class, 'index'])
        ->where('id', '[0-9]+');
    Route::post('/seat-requests/{id}/messages', [MessageController::class, 'store'])
        ->where('id', '[0-9]+')
        ->middleware(['throttle:chat-send', 'not.suspended']);

    // Chat read-state. Idempotent — no Idempotency-Key required.
    Route::post('/seat-requests/{id}/read', [ChatController::class, 'markRead'])
        ->where('id', '[0-9]+');
    Route::get('/me/chats/unread-summary', [ChatController::class, 'unreadSummary']);

    // Public driver profile (auth required so the response can include
    // caller-specific fields like `can_rate` + the eligible seat
    // request id; no PII like phone/email is exposed).
    Route::get('/drivers/{id}/profile', [PublicDriverController::class, 'show'])
        ->where('id', '[0-9]+');
    Route::post('/drivers/{id}/ratings', [PublicDriverController::class, 'rate'])
        ->where('id', '[0-9]+')->middleware('not.suspended');

    // Contact form — sends email to admin.
    Route::post('/contact', [ContactFormController::class, 'submit'])
        ->middleware('throttle:auth');

    // Notifications.
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])
        ->where('id', '[0-9a-fA-F\-]+');
    Route::delete('/notifications', [NotificationController::class, 'destroy']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroyOne'])
        ->where('id', '[0-9a-fA-F\-]+');

    // Device-token registry — feeds the FCM push pipeline.
    // The mobile client posts on sign-in + onTokenRefresh and deletes
    // on sign-out. Idempotent on both sides.
    Route::post('/me/devices', [DeviceTokenController::class, 'register']);
    Route::delete('/me/devices', [DeviceTokenController::class, 'unregister']);
});

Route::prefix('driver')->middleware(['auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::get('/profile', [DriverProfileController::class, 'show']);
    Route::post('/profile/photo', [DriverProfileController::class, 'uploadPhoto'])
        ->middleware(['throttle:media-upload', 'not.suspended']);
    Route::put('/vehicle', [DriverProfileController::class, 'upsertVehicle'])
        ->middleware('not.suspended');
    // Vehicle photos (multi) — canonical endpoints.
    Route::post('/vehicle/photos', [DriverProfileController::class, 'uploadVehiclePhoto'])
        ->middleware(['throttle:media-upload', 'not.suspended']);
    Route::delete('/vehicle/photos/{id}', [DriverProfileController::class, 'deleteVehiclePhoto'])
        ->where('id', '[0-9]+')->middleware('not.suspended');
    // Legacy single-photo alias — still routes to the new multi-photo
    // handler, which now requires a `kind` parameter. Kept so older
    // clients get a clear 422 (missing kind) instead of a 404.
    Route::post('/vehicle/photo', [DriverProfileController::class, 'uploadVehiclePhoto'])
        ->middleware(['throttle:media-upload', 'not.suspended']);
});

Route::prefix('auth')->group(function () {
    // Public — the signature in the URL IS the authentication.
    // Named `verification.verify` so Laravel's built-in VerifyEmail
    // notification URL generator finds it.
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->where('id', '[0-9]+')
        ->name('verification.verify');
});
