<?php

declare(strict_types=1);

use App\Mail\PasswordResetCodeMail;
use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

it('issues a reset code and emails it to a registered address', function () {
    User::factory()->create(['email' => 'u@demo.test']);

    $this->postJson('/v1/auth/forgot-password', ['email' => 'u@demo.test'])
        ->assertOk()
        ->assertJsonPath('data.message', 'إذا كان هذا البريد مسجلاً لدينا، فستصلك رسالة تحتوي على رمز الاستعادة.');

    expect(PasswordResetCode::where('email', 'u@demo.test')->count())->toBe(1);
    Mail::assertSent(PasswordResetCodeMail::class);
});

it('returns the same neutral 200 for an unknown email and sends nothing (enumeration-safe)', function () {
    $this->postJson('/v1/auth/forgot-password', ['email' => 'nobody@demo.test'])
        ->assertOk()
        ->assertJsonPath('data.message', 'إذا كان هذا البريد مسجلاً لدينا، فستصلك رسالة تحتوي على رمز الاستعادة.');

    expect(PasswordResetCode::count())->toBe(0);
    Mail::assertNothingSent();
});

it('rejects a malformed email with 422 validation_error', function () {
    $this->postJson('/v1/auth/forgot-password', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});
