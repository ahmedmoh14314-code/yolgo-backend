<?php

declare(strict_types=1);

use App\Services\Otp\WhatsAppN8nSender;
use Illuminate\Support\Facades\Http;

it('throws at construction when webhook URL is empty', function () {
    expect(fn () => new WhatsAppN8nSender(webhookUrl: ''))
        ->toThrow(RuntimeException::class);
});

it('throws at construction when webhook URL is null-like whitespace', function () {
    expect(fn () => new WhatsAppN8nSender(webhookUrl: '   '))
        ->toThrow(RuntimeException::class);
});

it('throws at construction on an http:// webhook URL when https is required', function () {
    expect(fn () => new WhatsAppN8nSender(webhookUrl: 'http://n8n.example/webhook/otp', requireHttps: true))
        ->toThrow(RuntimeException::class);
});

it('accepts an http:// webhook URL when https is NOT required (local/testing)', function () {
    $sender = new WhatsAppN8nSender(webhookUrl: 'http://n8n.example/webhook/otp', requireHttps: false);
    expect($sender)->toBeInstanceOf(WhatsAppN8nSender::class);
});

it('accepts an https:// webhook URL when https is required', function () {
    $sender = new WhatsAppN8nSender(webhookUrl: 'https://n8n.example/webhook/otp', requireHttps: true);
    expect($sender)->toBeInstanceOf(WhatsAppN8nSender::class);
});

it('POSTs {phone, code} as JSON to the configured webhook URL', function () {
    Http::fake([
        'https://n8n.example/webhook/otp' => Http::response(['ok' => true], 200),
    ]);

    $sender = new WhatsAppN8nSender(webhookUrl: 'https://n8n.example/webhook/otp');
    $sender->send('+963912345678', '123456');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://n8n.example/webhook/otp'
            && $request->method() === 'POST'
            && $request->header('Content-Type')[0] === 'application/json'
            && $request['phone'] === '+963912345678'
            && $request['code'] === '123456';
    });
});

it('throws a generic provider exception on a non-2xx response', function () {
    Http::fake([
        'https://n8n.example/webhook/otp' => Http::response(['error' => 'boom'], 500),
    ]);

    $sender = new WhatsAppN8nSender(webhookUrl: 'https://n8n.example/webhook/otp');

    expect(fn () => $sender->send('+963912345678', '123456'))
        ->toThrow(RuntimeException::class);
});

// Connection-failure path is handled by the same catch block as the 5xx
// path; simulating it reliably with Http::fake is awkward in Laravel 13 so
// we rely on the 5xx test above as the canonical "provider unreachable/
// unhappy → generic RuntimeException" proof.
