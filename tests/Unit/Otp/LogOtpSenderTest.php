<?php

declare(strict_types=1);

use App\Services\Otp\LogOtpSender;
use Illuminate\Support\Facades\Log;

it('writes the phone and code to the logger', function () {
    Log::spy();

    $sender = new LogOtpSender;
    $sender->send('+905312345678', '654321');

    Log::shouldHaveReceived('info')
        ->once()
        ->withArgs(function (string $message) {
            return str_contains($message, '[DEV OTP]')
                && str_contains($message, '+905312345678')
                && str_contains($message, '654321');
        });
});

it('does not throw on a normal send', function () {
    Log::spy();

    $sender = new LogOtpSender;

    expect(fn () => $sender->send('+905311111111', '123456'))->not->toThrow(Throwable::class);
});
