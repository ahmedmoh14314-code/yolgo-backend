<?php

declare(strict_types=1);

use App\Support\Sentry\BeforeSend;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

it('redacts email and OTP from the event message', function () {
    $event = Event::createEvent();
    $event->setMessage('login for user@example.com with otp 123456');

    $out = BeforeSend::handle($event, null);

    expect($out)->not->toBeNull();
    expect($out->getMessage())->not->toContain('user@example.com');
    expect($out->getMessage())->not->toContain('123456');
});

it('redacts a phone number inside an exception value', function () {
    $event = Event::createEvent();
    $event->setExceptions([
        new ExceptionDataBag(new RuntimeException('insert phone +963912345678 failed')),
    ]);

    $out = BeforeSend::handle($event, null);

    expect($out->getExceptions()[0]->getValue())->not->toContain('963912345678');
});

it('strips the request payload and user identity', function () {
    $event = Event::createEvent();
    $event->setRequest(['data' => 'password=secret&phone=+963912345678']);
    $event->setUser(UserDataBag::createFromUserIdentifier('7'));

    $out = BeforeSend::handle($event, null);

    expect($out->getRequest())->toBe([]);
    expect($out->getUser())->toBeNull();
});

it('leaves non-PII text intact', function () {
    expect(BeforeSend::scrub('TypeError: undefined method foo()'))
        ->toBe('TypeError: undefined method foo()');
});
