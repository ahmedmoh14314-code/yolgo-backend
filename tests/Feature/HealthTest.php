<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('responds to GET /v1/health with an ok status', function () {
    $response = $this->getJson('/v1/health');

    $response->assertOk();
    $response->assertJsonPath('data.status', 'ok');
    $response->assertJsonStructure([
        'data' => ['status', 'time', 'version'],
    ]);
});

it('returns a generic unavailable response when the database cannot be reached', function () {
    DB::connection()->beforeExecuting(function (string $query): void {
        if ($query === 'select 1') {
            throw new RuntimeException('database-secret-should-not-leak');
        }
    });

    $response = $this->getJson('/v1/health');

    $response
        ->assertStatus(503)
        ->assertJsonPath('data.status', 'unavailable');

    expect($response->getContent())->not->toContain('database-secret-should-not-leak');
});
