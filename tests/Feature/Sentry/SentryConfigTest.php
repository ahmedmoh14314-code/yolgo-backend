<?php

declare(strict_types=1);

use App\Exceptions\AccountSuspendedException;
use App\Exceptions\CannotBookWithActiveTripException;
use App\Exceptions\DriverNotEligibleException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InvalidGoogleTokenException;
use App\Exceptions\StateConflictException;
use App\Support\Sentry\BeforeSend;

it('is disabled by default — no DSN configured in the test environment', function () {
    expect(config('sentry.dsn'))->toBeEmpty();
});

it('does not enable performance tracing by default (crash reporting only)', function () {
    expect(config('sentry.traces_sample_rate'))->toBeNull();
});

it('keeps PII protections on', function () {
    expect(config('sentry.send_default_pii'))->toBeFalse();
    expect(config('sentry.before_send'))->toBe([BeforeSend::class, 'handle']);
    // SQL bindings must never be captured as breadcrumbs (would leak bound PII).
    expect(config('sentry.breadcrumbs.sql_bindings'))->toBeFalse();
});

it('ignores expected 4xx business exceptions so they are not reported as crashes', function () {
    $ignored = config('sentry.ignore_exceptions');

    expect($ignored)->toContain(StateConflictException::class)
        ->toContain(AccountSuspendedException::class)
        ->toContain(DriverNotEligibleException::class)
        ->toContain(IdempotencyConflictException::class)
        ->toContain(CannotBookWithActiveTripException::class)
        ->toContain(InvalidGoogleTokenException::class);
});
