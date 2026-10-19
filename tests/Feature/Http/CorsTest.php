<?php

declare(strict_types=1);

use App\Models\AdminUser;

const ADMIN_ORIGIN = 'https://mangerr.loqtasy.com';

it('allows the production admin origin to preflight the login endpoint', function () {
    $this->withHeaders([
        'Origin' => ADMIN_ORIGIN,
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'authorization,content-type,accept',
    ])->options('/v1/admin/auth/login')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', ADMIN_ORIGIN)
        ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS')
        ->assertHeader('Access-Control-Allow-Headers', 'accept, authorization, content-type, idempotency-key')
        ->assertHeader('Access-Control-Max-Age', '3600')
        ->assertHeaderMissing('Access-Control-Allow-Credentials');
});

it('adds the production admin origin to a successful login response', function () {
    $admin = AdminUser::factory()->create();

    $this->withHeader('Origin', ADMIN_ORIGIN)
        ->postJson('/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', ADMIN_ORIGIN);
});

it('adds the production admin origin to an authenticated response', function () {
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('cors-test', ['admin'])->plainTextToken;

    $this->withHeaders([
        'Origin' => ADMIN_ORIGIN,
        'Authorization' => "Bearer {$token}",
    ])->getJson('/v1/admin/me')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', ADMIN_ORIGIN);
});

it('preserves Vite localhost development origins', function (string $origin) {
    $this->withHeaders([
        'Origin' => $origin,
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'content-type',
    ])->options('/v1/admin/auth/login')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', $origin);
})->with([
    'localhost' => 'http://localhost:5173',
    'IPv4 loopback' => 'http://127.0.0.1:5173',
]);

it('does not allow untrusted browser origins', function () {
    $this->withHeaders([
        'Origin' => 'https://attacker.example',
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'authorization,content-type',
    ])->options('/v1/admin/auth/login')
        ->assertNoContent()
        ->assertHeaderMissing('Access-Control-Allow-Origin')
        ->assertHeaderMissing('Access-Control-Allow-Methods')
        ->assertHeaderMissing('Access-Control-Allow-Headers');
});

it('does not extend the admin browser policy to mobile API routes', function () {
    $this->withHeaders([
        'Origin' => ADMIN_ORIGIN,
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'authorization,content-type',
    ])->options('/v1/auth/login')
        ->assertHeaderMissing('Access-Control-Allow-Origin')
        ->assertHeaderMissing('Access-Control-Allow-Methods')
        ->assertHeaderMissing('Access-Control-Allow-Headers');
});
