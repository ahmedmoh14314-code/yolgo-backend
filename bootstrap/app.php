<?php

declare(strict_types=1);

use App\Exceptions\AccountSuspendedException;
use App\Exceptions\AdminAccountDisabledException;
use App\Exceptions\CannotBookWithActiveTripException;
use App\Exceptions\DriverNotEligibleException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InvalidGoogleTokenException;
use App\Exceptions\StateConflictException;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\SetLocale;
use App\Support\ApiResponse\ErrorEnvelope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Admin API — physically separate from the mobile routes in
            // api.php. Mounted under /v1/admin with the standard `api`
            // middleware group (route-model binding etc.); per-route auth +
            // throttling live inside routes/admin.php.
            Route::middleware('api')
                ->prefix('v1/admin')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global so pre-routing errors (404, 405) are localized too.
        $middleware->prepend(SetLocale::class);

        $middleware->alias([
            'idempotency' => EnsureIdempotency::class,
            'admin.role' => EnsureAdminRole::class,
            // Backstop that blocks suspended mobile users on write/action routes.
            'not.suspended' => EnsureNotSuspended::class,
            // Sanctum token-ability gate. Admin routes require the `admin`
            // ability (not just a valid admin token) — defence in depth.
            'abilities' => CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report unhandled exceptions to Sentry (no-op when SENTRY_LARAVEL_DSN
        // is unset). This is a reporting side effect only — the render()
        // mappings below still own the JSON error envelope. Business 4xx
        // exceptions are filtered via config/sentry.php `ignore_exceptions`.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn ($request) => $request->is('v1/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('v1/*') && ! $request->expectsJson()) {
                return null;
            }

            $details = [];
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $details[] = [
                        'field' => $field,
                        'code' => 'invalid',
                        'message' => $message,
                    ];
                }
            }

            return ErrorEnvelope::make(
                code: 'validation_error',
                message: __('errors.validation_error'),
                status: 422,
                details: $details,
            );
        });

        $exceptions->render(function (AuthenticationException $e) {
            return ErrorEnvelope::make(
                code: 'unauthenticated',
                message: __('errors.unauthenticated'),
                status: 401,
            );
        });

        $exceptions->render(function (InvalidGoogleTokenException $e) {
            // Generic message — never leak which check failed (signature /
            // audience / issuer / expiry / unverified email).
            return ErrorEnvelope::make(
                code: 'invalid_google_token',
                message: __('errors.invalid_google_token'),
                status: 401,
            );
        });

        $exceptions->render(function (AuthorizationException $e) {
            return ErrorEnvelope::make(
                code: 'forbidden',
                message: __('errors.forbidden'),
                status: 403,
            );
        });

        $exceptions->render(function (AccessDeniedHttpException $e) {
            return ErrorEnvelope::make(
                code: 'forbidden',
                message: __('errors.forbidden'),
                status: 403,
            );
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('v1/*') && ! $request->expectsJson()) {
                return null;
            }

            return ErrorEnvelope::make(
                code: 'not_found',
                message: __('errors.not_found'),
                status: 404,
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('v1/*') && ! $request->expectsJson()) {
                return null;
            }

            return ErrorEnvelope::make(
                code: 'rate_limited',
                message: __('errors.rate_limited'),
                status: 429,
            );
        });

        $exceptions->render(function (IdempotencyConflictException $e) {
            return ErrorEnvelope::make(
                code: 'idempotency_conflict',
                message: __('errors.idempotency_conflict'),
                status: 409,
            );
        });

        $exceptions->render(function (AdminAccountDisabledException $e) {
            return ErrorEnvelope::make(
                code: 'account_disabled',
                message: __('errors.account_disabled'),
                status: 403,
            );
        });

        $exceptions->render(function (AccountSuspendedException $e) {
            // Generic message ONLY — never expose the reason, note, the acting
            // admin, or the suspension window to the (suspended) user.
            return ErrorEnvelope::make(
                code: 'account_suspended',
                message: __('errors.account_suspended'),
                status: 403,
            );
        });

        $exceptions->render(function (StateConflictException $e) {
            return ErrorEnvelope::make(
                code: 'state_conflict',
                message: $e->getMessage() ?: __('errors.state_conflict'),
                status: 409,
                reason: $e->reason,
            );
        });

        $exceptions->render(function (CannotBookWithActiveTripException $e) {
            return ErrorEnvelope::make(
                code: 'cannot_book_with_active_trip',
                message: __('errors.cannot_book_with_active_trip'),
                status: 409,
            );
        });

        $exceptions->render(function (DriverNotEligibleException $e) {
            // Surface the specific blocker codes to the client so the
            // mobile app can show an actionable message (e.g. "add a profile
            // photo") instead of a generic "complete your profile".
            $details = array_map(
                static fn (string $code): array => [
                    'field' => 'profile',
                    'code' => $code,
                    'message' => $code,
                ],
                $e->blockers,
            );

            return ErrorEnvelope::make(
                code: 'driver_not_eligible',
                message: __('errors.driver_not_eligible'),
                status: 403,
                details: $details,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('v1/*') && ! $request->expectsJson()) {
                return null;
            }

            if (config('app.debug')) {
                return null;
            }

            return ErrorEnvelope::make(
                code: 'internal_error',
                message: __('errors.internal_error'),
                status: 500,
            );
        });
    })->create();
