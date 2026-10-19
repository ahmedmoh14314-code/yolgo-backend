<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use phpseclib3\Crypt\RSA;

beforeEach(function (): void {
    $this->firebaseCredentials = tempnam(sys_get_temp_dir(), 'firebase-');
    $privateKeyPem = RSA::createKey(1024)->toString('PKCS8');

    file_put_contents($this->firebaseCredentials, json_encode([
        'type' => 'service_account',
        'project_id' => 'rahal-test',
        'private_key_id' => 'test-key-id',
        'private_key' => $privateKeyPem,
        'client_email' => 'firebase-adminsdk@rahal-test.iam.gserviceaccount.com',
    ], JSON_THROW_ON_ERROR));

    Config::set([
        'app.env' => 'production',
        'app.debug' => false,
        'app.key' => 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=',
        'app.url' => 'https://api.example.com',
        'database.default' => 'mysql',
        'queue.default' => 'database',
        'cache.default' => 'database',
        'mail.default' => 'smtp',
        'services.google.client_id' => 'google-client-id',
        'firebase.projects.app.credentials' => $this->firebaseCredentials,
        'sentry.dsn' => null,
    ]);
});

afterEach(function (): void {
    if (is_string($this->firebaseCredentials) && file_exists($this->firebaseCredentials)) {
        unlink($this->firebaseCredentials);
    }
});

it('accepts a launch-ready production configuration without Sentry', function () {
    $this->artisan('app:production-check')
        ->expectsOutputToContain('WARN  Sentry reporting is not configured')
        ->assertSuccessful();
});

it('rejects unsafe production configuration', function (string $configKey, mixed $value, string $check) {
    Config::set($configKey, $value);

    $this->artisan('app:production-check')
        ->expectsOutputToContain("FAIL  {$check}")
        ->assertFailed();
})->with([
    'non-production environment' => ['app.env', 'staging', 'Application environment'],
    'debug mode' => ['app.debug', true, 'Debug mode'],
    'missing application key' => ['app.key', '', 'Application key'],
    'malformed application key' => ['app.key', 'definitely-invalid', 'Application key'],
    'non-HTTPS application URL' => ['app.url', 'http://api.example.com', 'Application URL'],
    'SQLite database' => ['database.default', 'sqlite', 'Database driver'],
    'synchronous queue' => ['queue.default', 'sync', 'Queue driver'],
    'null queue' => ['queue.default', 'null', 'Queue driver'],
    'array cache' => ['cache.default', 'array', 'Cache driver'],
    'null cache' => ['cache.default', 'null', 'Cache driver'],
    'log mailer' => ['mail.default', 'log', 'Mail transport'],
    'array mailer' => ['mail.default', 'array', 'Mail transport'],
    'missing Google client ID' => ['services.google.client_id', null, 'Google client ID'],
    'unreadable Firebase credentials' => ['firebase.projects.app.credentials', 'Z:\missing\firebase.json', 'Firebase credentials'],
]);

it('rejects malformed Firebase service-account credentials', function () {
    file_put_contents($this->firebaseCredentials, '{}');

    $this->artisan('app:production-check')
        ->expectsOutputToContain('FAIL  Firebase credentials')
        ->assertFailed();
});

it('does not gate production on the intentionally deferred OTP provider', function () {
    Config::set('otp.driver', 'log');

    $this->artisan('app:production-check')->assertSuccessful();
});
