<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 3);
$envFile = $root.'/.env';
$createdEnvFile = false;
if (! file_exists($envFile) && file_exists($root.'/.env.example')) {
    copy($root.'/.env.example', $envFile);
    $createdEnvFile = true;
}

if ($createdEnvFile) {
    register_shutdown_function(static function () use ($envFile): void {
        if (file_exists($envFile)) {
            @unlink($envFile);
        }
    });
}

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.example');
$app->make(ConsoleKernel::class)->bootstrap();

$workerIndex = (int) (getenv('CONCURRENCY_WORKER_INDEX') ?: 0);
$workerCount = (int) (getenv('CONCURRENCY_WORKER_COUNT') ?: 2);
$workingDir = (string) getenv('CONCURRENCY_WORKING_DIR');
$goFile = (string) getenv('CONCURRENCY_GO_FILE');
$resultFile = (string) getenv('CONCURRENCY_RESULT_FILE');
$password = (string) getenv('CONCURRENCY_PASSWORD');

file_put_contents($workingDir."/ready-{$workerIndex}", (string) getmypid());

while (! file_exists($goFile)) {
    usleep(25_000);
    clearstatcache(false, $goFile);
}

$paused = false;
DB::listen(function (QueryExecuted $query) use (&$paused, $workingDir, $workerIndex, $workerCount): void {
    $sql = strtolower($query->sql);
    if ($paused
        || ! str_starts_with(ltrim($sql), 'select')
        || ! str_contains($sql, 'password_reset_codes')
        || str_contains($sql, 'for update')) {
        return;
    }

    $paused = true;
    file_put_contents($workingDir."/selected-{$workerIndex}", 'selected');

    $deadline = microtime(true) + 15;
    while (count(glob($workingDir.'/selected-*') ?: []) < $workerCount) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Timed out waiting for password reset lookups.');
        }

        usleep(25_000);
        clearstatcache();
    }
});

$request = Request::create(
    '/v1/auth/reset-password',
    'POST',
    server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'REMOTE_ADDR' => '127.0.0.'.($workerIndex + 1),
    ],
    content: json_encode([
        'email' => 'concurrent-reset@example.com',
        'code' => '123456',
        'password' => $password,
        'password_confirmation' => $password,
    ], JSON_THROW_ON_ERROR),
);

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

file_put_contents($resultFile, json_encode([
    'status' => $response->getStatusCode(),
    'content' => $response->getContent(),
], JSON_THROW_ON_ERROR));
