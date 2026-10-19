<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use JsonException;

final class CheckProductionReadiness extends Command
{
    protected $signature = 'app:production-check';

    protected $description = 'Validate launch-critical production configuration without exposing secrets.';

    public function handle(): int
    {
        $databaseDriver = $this->driver('database', 'connections');
        $queueDriver = $this->driver('queue', 'connections');
        $cacheDriver = $this->driver('cache', 'stores');
        $mailDriver = $this->driver('mail', 'mailers', 'transport');
        $firebaseCredentials = config('firebase.projects.app.credentials');

        $checks = [
            'Application environment' => config('app.env') === 'production',
            'Debug mode' => config('app.debug') === false,
            'Application key' => $this->validApplicationKey(),
            'Application URL' => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https',
            'Database driver' => $databaseDriver !== null && $databaseDriver !== 'sqlite',
            'Queue driver' => $queueDriver !== null && ! in_array($queueDriver, ['sync', 'null', 'deferred', 'background'], true),
            'Cache driver' => $cacheDriver !== null && ! in_array($cacheDriver, ['array', 'null'], true),
            'Mail transport' => $mailDriver !== null && ! in_array($mailDriver, ['log', 'array'], true),
            'Google client ID' => filled(config('services.google.client_id')),
            'Firebase credentials' => $this->validFirebaseCredentials($firebaseCredentials),
            'Storage directory' => is_dir(storage_path()) && is_writable(storage_path()),
            'Bootstrap cache directory' => is_dir(base_path('bootstrap/cache')) && is_writable(base_path('bootstrap/cache')),
        ];

        $failed = false;

        foreach ($checks as $label => $passed) {
            if ($passed) {
                $this->line("<info>PASS</info>  {$label}");

                continue;
            }

            $this->line("<error>FAIL</error>  {$label}");
            $failed = true;
        }

        if (blank(config('sentry.dsn'))) {
            $this->line('<comment>WARN</comment>  Sentry reporting is not configured');
        } else {
            $this->line('<info>PASS</info>  Sentry reporting');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function driver(string $namespace, string $collection, string $driverKey = 'driver'): ?string
    {
        $connection = config("{$namespace}.default");

        if (! is_string($connection) || $connection === '') {
            return null;
        }

        $driver = config("{$namespace}.{$collection}.{$connection}.{$driverKey}");

        return is_string($driver) && $driver !== '' ? $driver : $connection;
    }

    private function validApplicationKey(): bool
    {
        $key = config('app.key');
        $cipher = config('app.cipher');

        if (! is_string($key) || $key === '' || ! is_string($cipher)) {
            return false;
        }

        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true);
        }

        return is_string($key) && Encrypter::supported($key, $cipher);
    }

    private function validFirebaseCredentials(mixed $credentials): bool
    {
        if (! is_string($credentials)
            || $credentials === ''
            || ! is_file($credentials)
            || ! is_readable($credentials)) {
            return false;
        }

        $contents = file_get_contents($credentials);

        if ($contents === false) {
            return false;
        }

        try {
            $serviceAccount = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (! is_array($serviceAccount)
            || ($serviceAccount['type'] ?? null) !== 'service_account'
            || ! is_string($serviceAccount['project_id'] ?? null)
            || $serviceAccount['project_id'] === ''
            || ! is_string($serviceAccount['client_email'] ?? null)
            || filter_var($serviceAccount['client_email'], FILTER_VALIDATE_EMAIL) === false
            || ! is_string($serviceAccount['private_key'] ?? null)
            || $serviceAccount['private_key'] === '') {
            return false;
        }

        return openssl_pkey_get_private($serviceAccount['private_key']) !== false;
    }
}
