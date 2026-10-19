<?php

declare(strict_types=1);

namespace Tests\Feature\Middleware;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AtomicIdempotencyConcurrencyTest extends TestCase
{
    private string $databaseName = 'rahal_idempotency_test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMysqlDatabase();

        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql.database', $this->databaseName);
        Config::set('cache.default', 'database');
        Config::set('cache.stores.database.connection', 'mysql');
        Config::set('idempotency.store', 'database');
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');

        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    public function test_concurrent_duplicate_http_requests_execute_once_and_replay_one_response(): void
    {
        $results = $this->runWorkers(2);

        $this->assertSame([201, 201], array_column($results, 'status'));
        $this->assertSame($results[0]['content'], $results[1]['content']);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('entity_type', 'idempotency_test')
            ->where('action', 'executed')
            ->count());
    }

    /**
     * @return list<array{status: int, content: string}>
     */
    private function runWorkers(int $count): array
    {
        $root = base_path();
        $workingDir = storage_path('framework/testing/concurrency/'.uniqid('idempotency_', true));
        mkdir($workingDir, 0777, true);

        $goFile = $workingDir.'/go';
        $processes = [];

        for ($index = 0; $index < $count; $index++) {
            $resultFile = $workingDir."/result-{$index}.json";
            $process = new Process(
                [PHP_BINARY, $root.'/tests/Support/Concurrency/IdempotencyConcurrencyWorker.php'],
                $root,
                [
                    'APP_ENV' => 'testing',
                    'APP_DEBUG' => 'false',
                    'APP_CONFIG_CACHE' => $workingDir."/config-{$index}.php",
                    'DB_CONNECTION' => 'mysql',
                    'DB_HOST' => '127.0.0.1',
                    'DB_PORT' => '3306',
                    'DB_DATABASE' => $this->databaseName,
                    'DB_USERNAME' => 'root',
                    'DB_PASSWORD' => '',
                    'CACHE_STORE' => 'database',
                    'IDEMPOTENCY_CACHE_STORE' => 'database',
                    'QUEUE_CONNECTION' => 'sync',
                    'SESSION_DRIVER' => 'array',
                    'CONCURRENCY_READY_FILE' => $workingDir."/ready-{$index}",
                    'CONCURRENCY_GO_FILE' => $goFile,
                    'CONCURRENCY_RESULT_FILE' => $resultFile,
                ],
            );
            $process->setTimeout(120);
            $process->start();

            $processes[] = [$process, $resultFile];
        }

        $this->waitForWorkers($workingDir, $count);
        file_put_contents($goFile, 'go');

        return array_map(function (array $entry): array {
            [$process, $resultFile] = $entry;
            $process->wait();

            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $this->assertFileExists($resultFile);

            return json_decode(file_get_contents($resultFile), true, 512, JSON_THROW_ON_ERROR);
        }, $processes);
    }

    private function waitForWorkers(string $directory, int $count): void
    {
        $deadline = microtime(true) + 15;

        while (count(glob($directory.'/ready-*') ?: []) < $count) {
            if (microtime(true) > $deadline) {
                $this->fail('Timed out waiting for idempotency workers.');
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
            $this->databaseName,
        ));
    }
}
