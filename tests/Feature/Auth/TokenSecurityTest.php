<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;

it('rejects a mobile token older than the configured 30 day lifetime', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile');
    $token->accessToken->forceFill(['created_at' => now()->subDays(31)])->save();

    $this->withToken($token->plainTextToken)
        ->getJson('/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('keeps a fresh mobile token valid', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('schedules expired Sanctum token pruning', function () {
    $commands = collect(app(Schedule::class)->events())
        ->pluck('command')
        ->filter()
        ->values();

    expect($commands->contains(
        fn (string $command): bool => str_contains($command, 'sanctum:prune-expired --hours=24')
    ))->toBeTrue();
});
