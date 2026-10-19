<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;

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
$app->instance(Messaging::class, Mockery::mock(Messaging::class));

Route::middleware(['api', 'idempotency'])
    ->post('/_test/concurrent-idempotency', function () {
        $executionId = (string) Str::uuid();

        DB::table('audit_logs')->insert([
            'user_id' => null,
            'entity_type' => 'idempotency_test',
            'entity_id' => 1,
            'action' => 'executed',
            'metadata' => null,
            'created_at' => now(),
        ]);

        usleep(300_000);

        return response()->json(['data' => ['execution_id' => $executionId]], 201);
    });

$readyFile = getenv('CONCURRENCY_READY_FILE') ?: '';
$goFile = getenv('CONCURRENCY_GO_FILE') ?: '';
$resultFile = getenv('CONCURRENCY_RESULT_FILE') ?: '';

file_put_contents($readyFile, (string) getmypid());

while (! file_exists($goFile)) {
    usleep(25_000);
    clearstatcache(false, $goFile);
}

$request = Request::create(
    '/_test/concurrent-idempotency',
    'POST',
    server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_IDEMPOTENCY_KEY' => 'concurrent-http-retry',
        'REMOTE_ADDR' => '127.0.0.1',
    ],
    content: json_encode(['value' => 'same'], JSON_THROW_ON_ERROR),
);

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

file_put_contents($resultFile, json_encode([
    'status' => $response->getStatusCode(),
    'content' => $response->getContent(),
], JSON_THROW_ON_ERROR));
