<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('throttles login after too many attempts from the same IP', function () {
    User::factory()->create([
        'email' => 'throttle@example.com',
        'password' => Hash::make('password123'),
    ]);

    // The `auth` limiter is 10/min. The 11th attempt must be rate-limited.
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/v1/auth/login', [
            'email' => 'throttle@example.com',
            'password' => 'wrong',
        ]);
    }

    $response = $this->postJson('/v1/auth/login', [
        'email' => 'throttle@example.com',
        'password' => 'wrong',
    ]);

    $response->assertStatus(429);
    $response->assertJsonPath('error.code', 'rate_limited');
});
