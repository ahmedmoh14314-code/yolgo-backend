<?php

declare(strict_types=1);

use App\Models\DeviceToken;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\AdminBroadcast;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use App\Notifications\SeatRequestRejected;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;

it('each priority notification class declares the fcm channel', function () {
    $user = User::factory()->create();

    $seatRequest = new SeatRequest;
    $seatRequest->id = 1;
    $seatRequest->trip_id = 1;

    expect((new SeatRequestCreated($seatRequest))->via($user))->toContain('fcm');
    expect((new SeatRequestAccepted($seatRequest))->via($user))->toContain('fcm');
    expect((new SeatRequestRejected($seatRequest))->via($user))->toContain('fcm');
});

it('each priority notification class produces a valid fcm payload shape', function () {
    $driver = User::factory()->create(['first_name' => 'أحمد']);
    $rider = User::factory()->create(['first_name' => 'سالم']);

    $trip = Trip::factory()->for($driver, 'driver')->create();
    $seatRequest = SeatRequest::factory()
        ->for($rider, 'user')
        ->for($trip)
        ->create();

    // Created (to driver) — references rider_name.
    $created = (new SeatRequestCreated($seatRequest))->toFcm($driver);
    expect($created)->toHaveKeys(['title', 'body', 'data']);
    expect($created['data']['type'])->toBe('seat_request_created');
    expect($created['data']['seat_request_id'])->toBe($seatRequest->id);

    // Accepted (to rider) — references driver_name.
    $accepted = (new SeatRequestAccepted($seatRequest))->toFcm($rider);
    expect($accepted['data']['type'])->toBe('seat_request_accepted');

    // Rejected (to rider) — minimal data.
    $rejected = (new SeatRequestRejected($seatRequest))->toFcm($rider);
    expect($rejected['data']['type'])->toBe('seat_request_rejected');
});

it('FcmChannel does not throw when the user has no registered device tokens', function () {
    $user = User::factory()->create();

    $seatRequest = SeatRequest::factory()
        ->for(User::factory(), 'user')
        ->for(Trip::factory()->for(User::factory(), 'driver'))
        ->create();

    // No tokens registered — the channel should short-circuit cleanly.
    $fakeMessaging = Mockery::mock(Messaging::class);
    // If our early-return logic works, sendMulticast is never called.
    $fakeMessaging->shouldNotReceive('sendMulticast');

    $channel = new FcmChannel($fakeMessaging);
    $channel->send($user, new SeatRequestCreated($seatRequest));

    expect(true)->toBeTrue();
});

it('FcmChannel sends to every registered device token for the user', function () {
    $driver = User::factory()->create();
    $rider = User::factory()->create();

    $trip = Trip::factory()->for($driver, 'driver')->create();
    $seatRequest = SeatRequest::factory()
        ->for($rider, 'user')
        ->for($trip)
        ->create();

    DeviceToken::create([
        'user_id' => $driver->id,
        'token' => 'device_A_token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);
    DeviceToken::create([
        'user_id' => $driver->id,
        'token' => 'device_B_token',
        'platform' => 'ios',
        'last_seen_at' => now(),
    ]);

    // MulticastSendReport is marked final — build a real one with two
    // success items instead of mocking it.
    $report = MulticastSendReport::withItems([
        SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'device_A_token'), []),
        SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'device_B_token'), []),
    ]);

    $fakeMessaging = Mockery::mock(Messaging::class);
    $fakeMessaging->shouldReceive('sendMulticast')
        ->once()
        ->withArgs(function ($message, $tokens) {
            return is_array($tokens)
                && in_array('device_A_token', $tokens, true)
                && in_array('device_B_token', $tokens, true);
        })
        ->andReturn($report);

    $channel = new FcmChannel($fakeMessaging);
    $channel->send($driver, new SeatRequestCreated($seatRequest));
});

it('FcmChannel prunes invalid tokens returned by Firebase', function () {
    $user = User::factory()->create();
    $seatRequest = SeatRequest::factory()
        ->for(User::factory(), 'user')
        ->for(Trip::factory()->for(User::factory(), 'driver'))
        ->create();

    DeviceToken::create([
        'user_id' => $user->id,
        'token' => 'stale_dead_token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);
    DeviceToken::create([
        'user_id' => $user->id,
        'token' => 'live_token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    // Build a real report: one success + one failure flagged as an
    // invalid token. `messageTargetWasInvalid()` matches the regex
    // /((not.+valid)|invalid).+token/i on the exception message.
    $report = MulticastSendReport::withItems([
        SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'live_token'), []),
        SendReport::failure(
            MessageTarget::with(MessageTarget::TOKEN, 'stale_dead_token'),
            new InvalidArgument('The registration token is invalid for token.'),
        ),
    ]);

    $fakeMessaging = Mockery::mock(Messaging::class);
    $fakeMessaging->shouldReceive('sendMulticast')->andReturn($report);

    $channel = new FcmChannel($fakeMessaging);
    $channel->send($user, new SeatRequestCreated($seatRequest));

    // Dead token is pruned; live token survives.
    $this->assertDatabaseMissing('device_tokens', ['token' => 'stale_dead_token']);
    $this->assertDatabaseHas('device_tokens', ['token' => 'live_token']);
});

it('FcmChannel swallows Firebase failures so database notifications still land', function () {
    $user = User::factory()->create();
    $seatRequest = SeatRequest::factory()
        ->for(User::factory(), 'user')
        ->for(Trip::factory()->for(User::factory(), 'driver'))
        ->create();

    DeviceToken::create([
        'user_id' => $user->id,
        'token' => 'any_token',
        'platform' => 'android',
        'last_seen_at' => now(),
    ]);

    $fakeMessaging = Mockery::mock(Messaging::class);
    $fakeMessaging->shouldReceive('sendMulticast')
        ->andThrow(new RuntimeException('Network down'));

    $channel = new FcmChannel($fakeMessaging);

    // Must NOT throw — the database channel already ran and we don't
    // want a push failure to surface as a 500 on the user's request.
    $channel->send($user, new SeatRequestCreated($seatRequest));
    expect(true)->toBeTrue();
});

it('ensures non-priority notification classes are not touched', function () {
    // Regression guard for notifications that must stay database-only.
    // Cancellation events (TripCancelled, BookingCancelled) are now
    // push-capable per the v1 decision to notify affected users
    // immediately, so they are no longer listed here. AdminBroadcast
    // remains database-only.
    $nonPriority = [
        AdminBroadcast::class,
    ];

    foreach ($nonPriority as $class) {
        if (! class_exists($class)) {
            continue;
        }
        $reflection = new ReflectionClass($class);
        $source = file_get_contents($reflection->getFileName());
        expect(str_contains($source, "'fcm'"))
            ->toBeFalse("{$class} must not declare the fcm channel in v1.");
    }
});

it('skips the push with one warning when Firebase is not configured', function () {
    Log::spy();
    $seatRequest = SeatRequest::factory()
        ->for(User::factory(), 'user')
        ->for(Trip::factory()->for(User::factory(), 'driver'))
        ->create();
    $driver = $seatRequest->trip->driver;
    $driver->deviceTokens()->create(['token' => 'tok-1', 'platform' => 'android', 'last_seen_at' => now()]);

    $resolutions = 0;
    $channel = new FcmChannel(function () use (&$resolutions) {
        $resolutions++;
        throw new RuntimeException('service-account.json missing');
    });

    $channel->send($driver, new SeatRequestCreated($seatRequest));
    $channel->send($driver, new SeatRequestCreated($seatRequest));

    expect($resolutions)->toBe(1);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => str_contains($message, 'not configured'));
});

it('delivers in-app notifications exactly once when Firebase is not configured', function () {
    // Real container wiring, no Firebase credentials in the test environment.
    config(['queue.default' => 'sync']);
    $seatRequest = SeatRequest::factory()
        ->for(User::factory(), 'user')
        ->for(Trip::factory()->for(User::factory(), 'driver'))
        ->create();
    $rider = $seatRequest->user;
    $rider->deviceTokens()->create(['token' => 'tok-r', 'platform' => 'android', 'last_seen_at' => now()]);

    $rider->notify(new SeatRequestAccepted($seatRequest));

    expect($rider->notifications()->count())->toBe(1)
        ->and($rider->notifications()->first()->data['type'])->toBe('seat_request_accepted');
});
