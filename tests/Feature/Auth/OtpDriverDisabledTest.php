<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Otp\NullOtpSender;
use App\Services\Otp\OtpSenderContract;
use App\Services\Otp\WhatsAppN8nSender;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/**
 * Locks in the v1 launch state: WhatsApp/n8n OTP delivery is DISABLED via
 * OTP_DRIVER=null. These tests prove the disabled driver is inert (no outbound
 * call to n8n/Meta) and that the flag is still a clean on/off switch — flip it
 * back to whatsapp_n8n and the real sender resolves again. See
 * docs/otp-whatsapp-disabled-v1.md.
 */
beforeEach(function () {
    // OTP logic here is about delivery wiring, not the rate limiter.
    test()->withoutMiddleware(ThrottleRequests::class);
});

it('resolves the no-op NullOtpSender when OTP_DRIVER is null (disabled)', function () {
    config(['otp.driver' => 'null']);

    expect(app(OtpSenderContract::class))->toBeInstanceOf(NullOtpSender::class);
});

it('send-otp makes no outbound HTTP call to n8n when delivery is disabled', function () {
    config(['otp.driver' => 'null']);
    Http::fake(); // any real provider call would be recorded here

    $user = User::factory()->phoneUnverified()->create();
    Sanctum::actingAs($user);

    $this->withHeader('Idempotency-Key', 'disabled-send-1')
        ->postJson('/v1/auth/send-otp')
        ->assertNoContent();

    // The null driver delivers nothing — no n8n/WhatsApp webhook is hit.
    Http::assertNothingSent();
});

it('still resolves the WhatsAppN8nSender when the flag is flipped back on (reversible)', function () {
    config([
        'otp.driver' => 'whatsapp_n8n',
        'otp.drivers.whatsapp_n8n.webhook_url' => 'https://n8n.example.test/webhook/otp',
    ]);

    expect(app(OtpSenderContract::class))->toBeInstanceOf(WhatsAppN8nSender::class);
});
