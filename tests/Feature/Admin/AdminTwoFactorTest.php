<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use PragmaRX\Google2FA\Google2FA;

function google2fa(): Google2FA
{
    return app(Google2FA::class);
}

function totpCode(string $secret): string
{
    return google2fa()->getCurrentOtp($secret);
}

/** A 6-digit code guaranteed different from (and thus invalid vs) the valid one. */
function wrongCode(string $valid): string
{
    return implode('', array_map(fn (string $d): string => (string) (((int) $d + 1) % 10), str_split($valid)));
}

function adminApiToken(AdminUser $admin): string
{
    return $admin->createToken('t', ['admin'])->plainTextToken;
}

/** Enrol + confirm an admin's 2FA directly (no HTTP), returning the secret. */
function enroll2fa(AdminUser $admin): string
{
    $secret = google2fa()->generateSecretKey();
    $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

    return $secret;
}

// --- setup + confirm -------------------------------------------------------

it('requires authentication to start 2FA setup', function () {
    $this->postJson('/v1/admin/auth/2fa/setup')->assertUnauthorized();
});

it('returns provisioning data and stores a pending (unconfirmed) secret on setup', function () {
    $admin = AdminUser::factory()->create();

    $res = $this->withToken(adminApiToken($admin))->postJson('/v1/admin/auth/2fa/setup')->assertOk();

    expect($res->json('data.secret'))->toBeString()
        ->and($res->json('data.otpauth_url'))->toStartWith('otpauth://')
        ->and($res->json('data.qr_data_uri'))->toStartWith('data:image/svg+xml;base64,');

    $admin->refresh();
    expect($admin->two_factor_secret)->not->toBeNull()
        ->and($admin->hasTwoFactorEnabled())->toBeFalse();
});

it('enables 2FA with a valid confirm code and audits it', function () {
    $admin = AdminUser::factory()->create();
    $token = adminApiToken($admin);
    $secret = $this->withToken($token)->postJson('/v1/admin/auth/2fa/setup')->json('data.secret');

    $this->withToken($token)->postJson('/v1/admin/auth/2fa/confirm', ['code' => totpCode($secret)])
        ->assertOk()->assertJsonPath('data.two_factor_enabled', true);

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeTrue();
    expect(AdminAuditLog::where('action', 'admin.2fa_enabled')->where('target_id', $admin->id)->count())->toBe(1);
});

it('rejects confirm with an invalid code and leaves 2FA off', function () {
    $admin = AdminUser::factory()->create();
    $token = adminApiToken($admin);
    $secret = $this->withToken($token)->postJson('/v1/admin/auth/2fa/setup')->json('data.secret');

    $this->withToken($token)->postJson('/v1/admin/auth/2fa/confirm', ['code' => wrongCode(totpCode($secret))])
        ->assertStatus(422);

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('rejects confirm when there is no pending setup', function () {
    $admin = AdminUser::factory()->create();
    $this->withToken(adminApiToken($admin))->postJson('/v1/admin/auth/2fa/confirm', ['code' => '123456'])
        ->assertStatus(422);
});

it('validates the code format on confirm', function () {
    $admin = AdminUser::factory()->create();
    $token = adminApiToken($admin);
    $this->withToken($token)->postJson('/v1/admin/auth/2fa/setup');

    $this->withToken($token)->postJson('/v1/admin/auth/2fa/confirm', ['code' => '12345'])->assertStatus(422);
    $this->withToken($token)->postJson('/v1/admin/auth/2fa/confirm', ['code' => 'abcdef'])->assertStatus(422);
});

// --- login challenge -------------------------------------------------------

it('returns a challenge (not a session) when a 2FA admin logs in', function () {
    $admin = AdminUser::factory()->create();
    enroll2fa($admin);

    $res = $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertOk();

    expect($res->json('data.two_factor_required'))->toBeTrue()
        ->and($res->json('data.challenge_token'))->toBeString()
        ->and($res->json('data.token'))->toBeNull();

    // Login is NOT complete: no session stamp.
    expect($admin->refresh()->last_login_at)->toBeNull();
});

it('completes the challenge with a valid code and issues a session', function () {
    $admin = AdminUser::factory()->create();
    $secret = enroll2fa($admin);

    $challenge = $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'password'])
        ->json('data.challenge_token');

    $res = $this->withToken($challenge)->postJson('/v1/admin/auth/2fa/challenge', ['code' => totpCode($secret)])
        ->assertOk();

    expect($res->json('data.token'))->toBeString()
        ->and($res->json('data.admin.email'))->toBe($admin->email);

    $admin->refresh();
    expect($admin->last_login_at)->not->toBeNull()
        // Single session: only the issued admin token survives (challenge gone).
        ->and($admin->tokens()->count())->toBe(1);
});

it('rejects the challenge with an invalid code', function () {
    $admin = AdminUser::factory()->create();
    $secret = enroll2fa($admin);
    $challenge = $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'password'])
        ->json('data.challenge_token');

    $this->withToken($challenge)->postJson('/v1/admin/auth/2fa/challenge', ['code' => wrongCode(totpCode($secret))])
        ->assertStatus(422);

    expect($admin->refresh()->last_login_at)->toBeNull();
});

it('forbids the challenge token from reaching normal admin routes', function () {
    $admin = AdminUser::factory()->create();
    enroll2fa($admin);
    $challenge = $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'password'])
        ->json('data.challenge_token');

    // Challenge token carries only the `2fa-challenge` ability.
    $this->withToken($challenge)->getJson('/v1/admin/me')->assertForbidden();
});

it('forbids a normal admin token from completing a challenge', function () {
    $admin = AdminUser::factory()->create();
    enroll2fa($admin);

    $this->withToken(adminApiToken($admin))
        ->postJson('/v1/admin/auth/2fa/challenge', ['code' => '123456'])
        ->assertForbidden();
});

it('logs a non-2FA admin in normally (unchanged flow)', function () {
    $admin = AdminUser::factory()->create();

    $res = $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertOk();

    expect($res->json('data.token'))->toBeString()
        ->and($res->json('data.admin.email'))->toBe($admin->email)
        ->and($res->json('data.two_factor_required'))->toBeNull();
});

it('still rejects a wrong password for a 2FA admin without issuing a challenge', function () {
    $admin = AdminUser::factory()->create();
    enroll2fa($admin);

    $this->postJson('/v1/admin/auth/login', ['email' => $admin->email, 'password' => 'wrong-password'])
        ->assertUnauthorized();
});

// --- disable ---------------------------------------------------------------

it('self-disables 2FA with a valid code and audits it', function () {
    $admin = AdminUser::factory()->create();
    $secret = enroll2fa($admin);

    $this->withToken(adminApiToken($admin))
        ->postJson('/v1/admin/auth/2fa/disable', ['code' => totpCode($secret)])
        ->assertOk()->assertJsonPath('data.two_factor_enabled', false);

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeFalse();
    expect(AdminAuditLog::where('action', 'admin.2fa_disabled')->where('target_id', $admin->id)->count())->toBe(1);
});

it('rejects disable with an invalid code and keeps 2FA on', function () {
    $admin = AdminUser::factory()->create();
    $secret = enroll2fa($admin);

    $this->withToken(adminApiToken($admin))
        ->postJson('/v1/admin/auth/2fa/disable', ['code' => wrongCode(totpCode($secret))])
        ->assertStatus(422);

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeTrue();
});

// --- super_admin recovery reset --------------------------------------------

it('lets a super_admin reset another admin 2FA and audits it', function () {
    $super = AdminUser::factory()->superAdmin()->create();
    $target = AdminUser::factory()->create();
    enroll2fa($target);

    $this->withToken(adminApiToken($super))
        ->postJson("/v1/admin/2fa/reset/{$target->id}")
        ->assertOk()->assertJsonPath('data.two_factor_enabled', false);

    expect($target->refresh()->hasTwoFactorEnabled())->toBeFalse();

    $log = AdminAuditLog::where('action', 'admin.2fa_reset')->where('target_id', $target->id)->sole();
    expect($log->admin_id)->toBe($super->id);
});

it('forbids a moderator from resetting 2FA', function () {
    $moderator = AdminUser::factory()->create();
    $target = AdminUser::factory()->create();
    enroll2fa($target);

    $this->withToken(adminApiToken($moderator))
        ->postJson("/v1/admin/2fa/reset/{$target->id}")
        ->assertForbidden();

    expect($target->refresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('lets a reset admin log in with password only again', function () {
    $super = AdminUser::factory()->superAdmin()->create();
    $target = AdminUser::factory()->create();
    enroll2fa($target);

    $this->withToken(adminApiToken($super))->postJson("/v1/admin/2fa/reset/{$target->id}")->assertOk();

    $res = $this->postJson('/v1/admin/auth/login', ['email' => $target->email, 'password' => 'password'])
        ->assertOk();
    expect($res->json('data.token'))->toBeString()
        ->and($res->json('data.two_factor_required'))->toBeNull();
});

// --- secret exposure -------------------------------------------------------

it('never exposes the TOTP secret and surfaces a two_factor_enabled flag on /me', function () {
    $admin = AdminUser::factory()->create();
    $token = adminApiToken($admin);

    // Pending secret stored, but /me must not leak it and reads as disabled.
    $secret = $this->withToken($token)->postJson('/v1/admin/auth/2fa/setup')->json('data.secret');
    $me = $this->withToken($token)->getJson('/v1/admin/me')->assertOk();
    expect($me->json('data'))->not->toHaveKey('two_factor_secret')
        ->and($me->json('data.two_factor_enabled'))->toBeFalse();
    expect(json_encode($me->json()))->not->toContain($secret);

    // After confirming, the flag flips on (still no secret).
    $this->withToken($token)->postJson('/v1/admin/auth/2fa/confirm', ['code' => totpCode($secret)])->assertOk();
    $this->withToken($token)->getJson('/v1/admin/me')->assertOk()
        ->assertJsonPath('data.two_factor_enabled', true);
});
