<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class PasswordResetConcurrencyTest extends TestCase
{
    private string $databaseName = 'yolgo_password_reset_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareMysqlDatabase();
        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql.database', $this->databaseName);
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    public function test_a_password_reset_code_can_only_be_consumed_once_concurrently(): void
    {
        $user = User::factory()->create([
            'email' => 'concurrent-reset@example.com',
            'password' => Hash::make('old-password'),
        ]);
        PasswordResetCode::create([
            'email' => $user->email,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(15),
            'attempts' => 0,
        ]);

        $results = $this->runWorkers(['new-password-one', 'new-password-two']);

        $this->assertSame([200, 422], collect($results)->pluck('status')->sort()->values()->all());
        $this->assertSame(1, PasswordResetCode::query()->whereNotNull('used_at')->count());

        $user->refresh();
        $this->assertTrue(
            Hash::check('new-password-one', (string) $user->password)
            || Hash::check('new-password-two', (string) $user->password)
        );
    }

    /**
     * @param  list<string>  $passwords
     * @return list<array{status: int, content: string}>
     */
    private function runWorkers(array $passwords): array
    {
        $root = base_path();
        $workingDir = storage_path('framework/testing/concurrency/'.uniqid('password_reset_', true));
        mkdir($workingDir, 0777, true);

        $goFile = $workingDir.'/go';
        $processes = [];

        foreach ($passwords as $index => $password) {
            $resultFile = $workingDir."/result-{$index}.json";
            $process = new Process(
                [PHP_BINARY, $root.'/tests/Support/Concurrency/PasswordResetConcurrencyWorker.php'],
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
                    'BCRYPT_ROUNDS' => '4',
                    'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync',
                    'SESSION_DRIVER' => 'array',
                    'CONCURRENCY_WORKER_INDEX' => (string) $index,
                    'CONCURRENCY_WORKER_COUNT' => (string) count($passwords),
                    'CONCURRENCY_WORKING_DIR' => $workingDir,
                    'CONCURRENCY_GO_FILE' => $goFile,
                    'CONCURRENCY_RESULT_FILE' => $resultFile,
                    'CONCURRENCY_PASSWORD' => $password,
                ],
            );
            $process->setTimeout(120);
            $process->start();
            $processes[] = [$process, $resultFile];
        }

        $this->waitForFiles($workingDir.'/ready-*', count($passwords));
        file_put_contents($goFile, 'go');

        return array_map(function (array $entry): array {
            [$process, $resultFile] = $entry;
            $process->wait();

            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $this->assertFileExists($resultFile);

            return json_decode(file_get_contents($resultFile), true, 512, JSON_THROW_ON_ERROR);
        }, $processes);
    }

    private function waitForFiles(string $pattern, int $count): void
    {
        $deadline = microtime(true) + 15;
        while (count(glob($pattern) ?: []) < $count) {
            if (microtime(true) > $deadline) {
                $this->fail('Timed out waiting for password reset workers.');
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
