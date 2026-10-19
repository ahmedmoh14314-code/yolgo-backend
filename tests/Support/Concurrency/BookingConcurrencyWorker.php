<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\SeatRequest\SeatRequestService;
use App\Services\Trip\TripService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Notification;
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

Notification::fake();

$readyFile = getenv('CONCURRENCY_READY_FILE') ?: null;
$goFile = getenv('CONCURRENCY_GO_FILE') ?: null;
$resultFile = getenv('CONCURRENCY_RESULT_FILE') ?: null;
$action = getenv('CONCURRENCY_ACTION') ?: '';

$payload = [];
$rawPayload = getenv('CONCURRENCY_PAYLOAD');
if (is_string($rawPayload) && $rawPayload !== '') {
    $payload = json_decode($rawPayload, true, 512, JSON_THROW_ON_ERROR);
}

if (is_string($readyFile) && $readyFile !== '') {
    file_put_contents($readyFile, (string) getmypid());
}

if (is_string($goFile) && $goFile !== '') {
    while (! file_exists($goFile)) {
        usleep(25_000);
        clearstatcache(false, $goFile);
    }
}

$result = ['ok' => false];
$exitCode = 0;

try {
    $result = match ($action) {
        'create_request' => (static function () use ($payload): array {
            $rider = User::findOrFail((int) $payload['rider_id']);
            $seatRequest = app(SeatRequestService::class)->create($rider, (int) $payload['trip_id']);

            return [
                'ok' => true,
                'seat_request_id' => $seatRequest->id,
                'status' => $seatRequest->status,
                'trip_id' => $seatRequest->trip_id,
            ];
        })(),
        'accept' => (static function () use ($payload): array {
            $driver = User::findOrFail((int) $payload['driver_id']);
            $seatRequestId = (int) $payload['seat_request_id'];
            $seatRequest = app(SeatRequestService::class)->accept($driver, $seatRequestId);

            return [
                'ok' => true,
                'seat_request_id' => $seatRequest->id,
                'status' => $seatRequest->status,
                'trip_id' => $seatRequest->trip_id,
                'available_seats' => $seatRequest->trip?->available_seats,
                'trip_status' => $seatRequest->trip?->status,
            ];
        })(),
        'cancel_booking' => (static function () use ($payload): array {
            $actor = User::findOrFail((int) $payload['actor_id']);
            $seatRequestId = (int) $payload['seat_request_id'];
            $seatRequest = app(SeatRequestService::class)->cancel($actor, $seatRequestId);

            return [
                'ok' => true,
                'seat_request_id' => $seatRequest->id,
                'status' => $seatRequest->status,
                'trip_id' => $seatRequest->trip_id,
                'available_seats' => $seatRequest->trip?->available_seats,
                'trip_status' => $seatRequest->trip?->status,
            ];
        })(),
        'start_trip' => (static function () use ($payload): array {
            $driver = User::findOrFail((int) $payload['driver_id']);
            $trip = app(TripService::class)->start($driver, (int) $payload['trip_id']);

            return [
                'ok' => true,
                'trip_id' => $trip->id,
                'status' => $trip->status,
                'available_seats' => $trip->available_seats,
            ];
        })(),
        'complete_trip' => (static function () use ($payload): array {
            $driver = User::findOrFail((int) $payload['driver_id']);
            $trip = app(TripService::class)->complete($driver, (int) $payload['trip_id']);

            return [
                'ok' => true,
                'trip_id' => $trip->id,
                'status' => $trip->status,
                'available_seats' => $trip->available_seats,
            ];
        })(),
        'cancel_trip' => (static function () use ($payload): array {
            $driver = User::findOrFail((int) $payload['driver_id']);
            $trip = app(TripService::class)->cancelTrip($driver, (int) $payload['trip_id']);

            return [
                'ok' => true,
                'trip_id' => $trip->id,
                'status' => $trip->status,
                'available_seats' => $trip->available_seats,
            ];
        })(),
        default => throw new RuntimeException('Unknown concurrency action: '.$action),
    };

    $exitCode = 0;
} catch (Throwable $e) {
    $result = [
        'ok' => false,
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ];
}

if (is_string($resultFile) && $resultFile !== '') {
    file_put_contents($resultFile, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
} else {
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
}

exit($exitCode);
