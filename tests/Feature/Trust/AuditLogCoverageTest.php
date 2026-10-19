<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Otp\OtpSenderContract;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Audit coverage for the non-lifecycle trust events
|--------------------------------------------------------------------------
| account_type.switched / user.phone_verified / user.email_verified were
| trust events with NO audit-trail test before the audit_logs table landed.
| They each have exactly one intended actor and entity — pinned here.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

it('records account_type.switched when a rider switches to driver', function () {
    $user = User::factory()->create(); // rider by default
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me/account-type', ['account_type' => 'driver'])->assertOk();

    $row = AuditLog::where('entity_type', 'account_type')->where('action', 'switched')->sole();
    expect($row->entity_id)->toBe($user->id);
    expect($row->user_id)->toBe($user->id);
    expect($row->metadata['to'])->toBe('driver');
});

it('records user.phone_verified on a successful OTP verify', function () {
    $spy = new class implements OtpSenderContract
    {
        public ?string $lastCode = null;

        public function send(string $phone, string $code): void
        {
            $this->lastCode = $code;
        }
    };
    app()->instance(OtpSenderContract::class, $spy);

    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'audit-otp')->postJson('/v1/auth/send-otp')->assertNoContent();
    $this->postJson('/v1/auth/verify-otp', ['code' => $spy->lastCode])->assertNoContent();

    $row = AuditLog::where('entity_type', 'user')->where('action', 'phone_verified')->sole();
    expect($row->entity_id)->toBe($user->id);
    expect($row->user_id)->toBe($user->id);
});

it('records user.email_verified on a valid signed verification URL', function () {
    $user = User::factory()->emailUnverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->get($url)->assertOk();

    $row = AuditLog::where('entity_type', 'user')->where('action', 'email_verified')->sole();
    expect($row->entity_id)->toBe($user->id);
    expect($row->user_id)->toBe($user->id);
});
