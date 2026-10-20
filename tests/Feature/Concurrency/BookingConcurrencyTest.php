<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\SeatRequest\SeatRequestService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class BookingConcurrencyTest extends TestCase
{
    private string $databaseName = 'yolgo_booking_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMysqlDatabase();

        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql.database', $this->databaseName);
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');

        Artisan::call('migrate:fresh', [
            '--force' => true,
        ]);
    }

    public function test_concurrent_accept_only_decrements_seats_once(): void
    {
        [$driver, $trip, $rider, $seatRequest] = $this->seedPublishedTripWithPendingRequest(1);

        $results = $this->runWorkers('accept', [
            [
                'driver_id' => $driver->id,
                'seat_request_id' => $seatRequest->id,
            ],
            [
                'driver_id' => $driver->id,
                'seat_request_id' => $seatRequest->id,
            ],
        ]);

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);

        $this->assertDatabaseHas('seat_requests', [
            'id' => $seatRequest->id,
            'status' => SeatRequest::STATUS_ACCEPTED,
        ]);

        $this->assertSame(0, (int) $trip->fresh()->available_seats);
        $this->assertSame(Trip::STATUS_FULL, $trip->fresh()->status);
        $this->assertNotNull($seatRequest->fresh()->was_accepted_at);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'seat_request')
            ->where('action', 'accepted')
            ->where('entity_id', $seatRequest->id)
            ->count());
    }

    public function test_request_created_notification_is_queued_after_commit(): void
    {
        [$driver, $trip] = $this->seedPublishedTrip(2);
        $rider = User::factory()->create();
        $transactionLevels = [];

        Config::set('queue.default', 'database');
        Config::set('queue.connections.database.connection', 'mysql');
        Event::listen(JobQueueing::class, function () use (&$transactionLevels): void {
            $transactionLevels[] = DB::transactionLevel();
        });

        app(SeatRequestService::class)->create($rider, $trip->id);

        $this->assertNotEmpty($transactionLevels);
        $this->assertSame([0], array_values(array_unique($transactionLevels)));
    }

    public function test_concurrent_duplicate_requests_create_one_active_request(): void
    {
        [$driver, $trip] = $this->seedPublishedTrip(2);
        $rider = User::factory()->create();

        $results = $this->runWorkers('create_request', [
            [
                'rider_id' => $rider->id,
                'trip_id' => $trip->id,
            ],
            [
                'rider_id' => $rider->id,
                'trip_id' => $trip->id,
            ],
        ]);

        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertContains('App\\Exceptions\\StateConflictException', array_column($results, 'exception'));
        $this->assertSame(1, SeatRequest::query()
            ->where('user_id', $rider->id)
            ->where('trip_id', $trip->id)
            ->whereNotNull('active_slot')
            ->count());
    }

    public function test_competing_accepts_conserve_the_last_seat(): void
    {
        [$driver, $trip] = $this->seedPublishedTrip(1);
        $requests = collect([User::factory()->create(), User::factory()->create()])
            ->map(fn (User $rider): SeatRequest => SeatRequest::factory()->create([
                'user_id' => $rider->id,
                'trip_id' => $trip->id,
                'status' => SeatRequest::STATUS_PENDING,
            ]));

        $results = $this->runWorkers('accept', $requests
            ->map(fn (SeatRequest $request): array => [
                'driver_id' => $driver->id,
                'seat_request_id' => $request->id,
            ])
            ->all());

        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertSame(1, $trip->seatRequests()->where('status', SeatRequest::STATUS_ACCEPTED)->count());
        $this->assertSame(1, $trip->seatRequests()->where('status', SeatRequest::STATUS_PENDING)->count());
        $this->assertSame(0, (int) $trip->fresh()->available_seats);
        $this->assertSame(Trip::STATUS_FULL, $trip->fresh()->status);
    }

    public function test_deadlock_is_retried_before_accepting(): void
    {
        [$driver, $trip, $rider, $seatRequest] = $this->seedPublishedTripWithPendingRequest(1);
        $injected = false;

        DB::listen(function (QueryExecuted $query) use (&$injected): void {
            if (! $injected && str_contains(strtolower($query->sql), 'for update')) {
                $injected = true;

                throw new \PDOException('Deadlock found when trying to get lock', 40001);
            }
        });

        $accepted = app(SeatRequestService::class)->accept($driver, $seatRequest->id);

        $this->assertTrue($injected);
        $this->assertSame(SeatRequest::STATUS_ACCEPTED, $accepted->status);
        $this->assertSame(0, (int) $trip->fresh()->available_seats);
    }

    public function test_concurrent_cancel_restores_seats_once(): void
    {
        [$driver, $trip, $rider, $seatRequest] = $this->seedFullTripWithAcceptedRequest();

        $results = $this->runWorkers('cancel_booking', [
            [
                'actor_id' => $rider->id,
                'seat_request_id' => $seatRequest->id,
            ],
            [
                'actor_id' => $rider->id,
                'seat_request_id' => $seatRequest->id,
            ],
        ]);

        $this->assertCount(2, $results);
        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertContains('App\\Exceptions\\StateConflictException', array_column($results, 'exception'));

        $freshTrip = $trip->fresh();
        $freshSeatRequest = $seatRequest->fresh();
        $this->assertSame(1, (int) $freshTrip->available_seats);
        $this->assertSame(Trip::STATUS_PUBLISHED, $freshTrip->status);
        $this->assertSame(SeatRequest::STATUS_CANCELLED, $freshSeatRequest->status);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'seat_request')
            ->where('action', 'cancelled')
            ->where('entity_id', $seatRequest->id)
            ->count());
    }

    public function test_concurrent_trip_start_transitions_once(): void
    {
        [$driver, $trip] = $this->seedPublishedTrip(2);

        $results = $this->runWorkers('start_trip', [
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
        ]);

        $this->assertCount(2, $results);
        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertContains('App\\Exceptions\\StateConflictException', array_column($results, 'exception'));

        $freshTrip = $trip->fresh();
        $this->assertSame(Trip::STATUS_IN_PROGRESS, $freshTrip->status);
        $this->assertSame(2, (int) $freshTrip->available_seats);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'trip')
            ->where('action', 'started')
            ->where('entity_id', $trip->id)
            ->count());
    }

    public function test_concurrent_trip_complete_transitions_once(): void
    {
        [$driver, $trip] = $this->seedInProgressTrip(2);

        $results = $this->runWorkers('complete_trip', [
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
        ]);

        $this->assertCount(2, $results);
        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertContains('App\\Exceptions\\StateConflictException', array_column($results, 'exception'));

        $freshTrip = $trip->fresh();
        $this->assertSame(Trip::STATUS_COMPLETED, $freshTrip->status);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'trip')
            ->where('action', 'completed')
            ->where('entity_id', $trip->id)
            ->count());
    }

    public function test_concurrent_trip_cancel_transitions_once(): void
    {
        [$driver, $trip, $rider, $acceptedRequest] = $this->seedFullTripWithAcceptedRequest();
        $pendingRequest = SeatRequest::factory()->create([
            'user_id' => User::factory()->create()->id,
            'trip_id' => $trip->id,
            'status' => SeatRequest::STATUS_PENDING,
        ]);

        $results = $this->runWorkers('cancel_trip', [
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
            [
                'driver_id' => $driver->id,
                'trip_id' => $trip->id,
            ],
        ]);

        $this->assertContains(true, array_column($results, 'ok'));
        $this->assertContains(false, array_column($results, 'ok'));
        $this->assertContains('App\\Exceptions\\StateConflictException', array_column($results, 'exception'));
        $this->assertSame(Trip::STATUS_CANCELLED, $trip->fresh()->status);
        $this->assertSame(SeatRequest::STATUS_CANCELLED, $acceptedRequest->fresh()->status);
        $this->assertSame(SeatRequest::STATUS_CANCELLED, $pendingRequest->fresh()->status);
        $this->assertSame(0, $trip->seatRequests()->whereNotNull('active_slot')->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'trip')
            ->where('action', 'cancelled')
            ->where('entity_id', $trip->id)
            ->count());
    }

    /**
     * @return array{0: User, 1: Trip, 2: User, 3: SeatRequest}
     */
    private function seedPublishedTripWithPendingRequest(int $availableSeats): array
    {
        [$driver, $trip] = $this->seedPublishedTrip($availableSeats);
        $rider = User::factory()->create();
        $seatRequest = SeatRequest::factory()->create([
            'user_id' => $rider->id,
            'trip_id' => $trip->id,
            'status' => SeatRequest::STATUS_PENDING,
        ]);

        return [$driver, $trip, $rider, $seatRequest];
    }

    /**
     * @return array{0: User, 1: Trip, 2: User, 3: SeatRequest}
     */
    private function seedFullTripWithAcceptedRequest(): array
    {
        [$driver, $trip] = $this->seedPublishedTrip(0, Trip::STATUS_FULL);
        $rider = User::factory()->create();
        $seatRequest = SeatRequest::factory()->accepted()->create([
            'user_id' => $rider->id,
            'trip_id' => $trip->id,
        ]);

        return [$driver, $trip, $rider, $seatRequest];
    }

    /**
     * @return array{0: User, 1: Trip}
     */
    private function seedPublishedTrip(int $availableSeats, string $status = Trip::STATUS_PUBLISHED): array
    {
        $driver = User::factory()->create(['profile_photo_path' => 'photos/driver.jpg']);
        Vehicle::factory()->for($driver)->create();
        $trip = Trip::factory()->create([
            'driver_id' => $driver->id,
            'status' => $status,
            'available_seats' => $availableSeats,
        ]);

        return [$driver, $trip];
    }

    /**
     * @return array{0: User, 1: Trip}
     */
    private function seedInProgressTrip(int $availableSeats): array
    {
        [$driver, $trip] = $this->seedPublishedTrip($availableSeats, Trip::STATUS_IN_PROGRESS);

        return [$driver, $trip];
    }

    /**
     * @param  array<int, array<string, int>>  $payloads
     * @return array<int, array<string, mixed>>
     */
    private function runWorkers(string $action, array $payloads): array
    {
        $root = base_path();
        $workingDir = storage_path('framework/testing/concurrency/'.uniqid('booking_', true));
        if (! is_dir($workingDir)) {
            mkdir($workingDir, 0777, true);
        }

        $goFile = $workingDir.'/go';
        $processes = [];

        foreach ($payloads as $index => $payload) {
            $readyFile = $workingDir."/ready-{$index}";
            $resultFile = $workingDir."/result-{$index}.json";

            $env = [
                'APP_ENV' => 'testing',
                'APP_DEBUG' => 'false',
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '3306',
                'DB_DATABASE' => $this->databaseName,
                'DB_USERNAME' => 'root',
                'DB_PASSWORD' => '',
                'QUEUE_CONNECTION' => 'sync',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'APP_CONFIG_CACHE' => $workingDir.'/config.php',
                'CONCURRENCY_ACTION' => $action,
                'CONCURRENCY_PAYLOAD' => json_encode($payload, JSON_THROW_ON_ERROR),
                'CONCURRENCY_READY_FILE' => $readyFile,
                'CONCURRENCY_GO_FILE' => $goFile,
                'CONCURRENCY_RESULT_FILE' => $resultFile,
            ];

            $process = new Process([PHP_BINARY, $root.'/tests/Support/Concurrency/BookingConcurrencyWorker.php'], $root, $env);
            $process->setTimeout(120);
            $process->start();

            $processes[] = [
                'process' => $process,
                'result_file' => $resultFile,
            ];
        }

        $this->waitForReadyFiles($workingDir, count($payloads));
        file_put_contents($goFile, 'go');

        $results = [];

        foreach ($processes as $entry) {
            /** @var Process $process */
            $process = $entry['process'];
            $process->wait();

            $this->assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput().$process->getOutput()
            );

            $this->assertFileExists($entry['result_file']);
            $results[] = json_decode(file_get_contents($entry['result_file']), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    }

    private function waitForReadyFiles(string $directory, int $count): void
    {
        $deadline = microtime(true) + 15;

        while (true) {
            $readyFiles = glob($directory.'/ready-*') ?: [];
            if (count($readyFiles) >= $count) {
                return;
            }

            if (microtime(true) > $deadline) {
                $this->fail('Timed out waiting for concurrency workers to be ready.');
            }

            usleep(50_000);
            clearstatcache();
        }
    }

    private function prepareMysqlDatabase(): void
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
        $pdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->databaseName
        ));
    }
}
