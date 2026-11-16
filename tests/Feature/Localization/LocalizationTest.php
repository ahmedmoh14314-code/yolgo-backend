<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\SeatRequestAccepted;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mime\Email;

/*
|--------------------------------------------------------------------------
| Backend localization foundation
|--------------------------------------------------------------------------
|
| English is the default and fallback language. "tr" is enabled here with a
| few stand-in lines (Lang::addLines) so locale switching is observable
| before the real lang/tr files exist. Only human-readable copy may change
| with the locale; status codes, error codes and JSON shape never do.
|
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);

    config(['app.supported_locales' => ['en', 'tr']]);

    Lang::addLines([
        'errors.validation_error' => '[tr] validation error',
        'errors.unauthenticated' => '[tr] unauthenticated',
        'auth.validation.email_required' => '[tr] email required',
        'notifications.seat_request_accepted.title' => '[tr] request accepted',
        'mail.verify_email.subject' => '[tr] verify subject',
        'mail.public_support.subject' => '[tr] support subject',
        'support.categories.account_deletion' => '[tr] account deletion',
    ], 'tr');
});

function l10nDriverTrip(array $overrides = []): array
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->create(['seat_count' => 8]);
    $trip = Trip::factory()->create(array_merge([
        'driver_id' => $driver->id,
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
    ], $overrides));

    return [$driver, $trip];
}

function l10nQueuedJob(): Job
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('payload')->andReturn([]);

    return $job;
}

function l10nLastEmail(Closure $send): Email
{
    config(['mail.default' => 'array']);
    $transport = Mail::mailer('array')->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(ArrayTransport::class);
    $transport->flush();

    $send();

    return $transport->messages()->last()->getOriginalMessage();
}

// ──────────────────────────────────────────────────────────────────
// 1. English default + unsupported-language fallback
// ──────────────────────────────────────────────────────────────────

it('responds in English when no language is requested', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonPath('error.message', 'The given data was invalid.');

    expect(config('app.locale'))->toBe('en')
        ->and(config('app.fallback_locale'))->toBe('en')
        ->and(config('app.default_locale'))->toBe('en');
});

it('falls back to English for an unsupported or malformed Accept-Language', function (string $header) {
    $this->withHeader('Accept-Language', $header)
        ->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('error.message', 'The given data was invalid.');
})->with([
    'arabic' => 'ar',
    'arabic with region' => 'ar-SY,ar;q=0.9',
    'german' => 'de-DE',
    'wildcard' => '*',
    'garbage' => ';;;q=,',
    'empty' => '',
]);

it('negotiates a supported language from Accept-Language', function (string $header, string $expected) {
    $this->withHeader('Accept-Language', $header)
        ->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Language', $expected);
})->with([
    'turkish' => ['tr', 'tr'],
    'turkish with region' => ['tr-TR', 'tr'],
    'quality weighted' => ['de;q=1.0, tr;q=0.5', 'tr'],
    'english preferred over turkish' => ['en-GB, tr;q=0.8', 'en'],
]);

it('does not offer Turkish until it is listed in supported_locales', function () {
    config(['app.supported_locales' => ['en']]);

    $this->withHeader('Accept-Language', 'tr')
        ->postJson('/v1/auth/login', [])
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('error.message', 'The given data was invalid.');
});

it('falls back to the English line for keys a supported locale has not translated', function () {
    $response = $this->withHeader('Accept-Language', 'tr')
        ->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonPath('error.message', '[tr] validation error');

    $details = collect($response->json('error.details'))->keyBy('field');

    expect($details['email']['message'])->toBe('[tr] email required')
        ->and($details['password']['message'])->toBe('The password is required.');
});

// ──────────────────────────────────────────────────────────────────
// 2. Validation, authentication, trip and seat-request messages
// ──────────────────────────────────────────────────────────────────

it('returns English validation messages, including framework default rules', function () {
    $response = $this->postJson('/v1/auth/login', [
        'email' => 'not-an-email',
        'password' => ['not', 'a', 'string'],
    ])->assertStatus(422);

    $details = collect($response->json('error.details'))->keyBy('field');

    expect($details['email'])->toBe(['field' => 'email', 'code' => 'invalid', 'message' => 'The email address is invalid.'])
        ->and($details['password']['code'])->toBe('invalid')
        ->and($details['password']['message'])->toBe('The password field must be a string.');
});

it('returns English authentication messages', function () {
    $this->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonPath('error.message', 'You need to sign in to do this.');

    $user = User::factory()->create(['email' => 'rider@example.com']);

    $this->postJson('/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonPath('error.message', 'You need to sign in to do this.');

    $this->postJson('/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()
        ->assertJsonPath('data.message', 'If this email address is registered with us, you will receive an email with a reset code.');
});

it('returns English trip state-conflict messages', function () {
    [$driver, $trip] = l10nDriverTrip(['status' => Trip::STATUS_PUBLISHED]);
    Sanctum::actingAs($driver);

    $this->postJson("/v1/trips/{$trip->id}/complete")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict')
        ->assertJsonPath('error.message', 'This trip is not currently in progress.');

    [$driver, $cancelled] = l10nDriverTrip(['status' => Trip::STATUS_CANCELLED]);
    Sanctum::actingAs($driver);

    $this->patchJson("/v1/trips/{$cancelled->id}", ['price' => 100])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict')
        ->assertJsonPath('error.message', 'This trip has ended and can no longer be edited.');
});

it('keeps the substrings the mobile edit-trip screen matches on', function () {
    // EditTripScreen picks its UI response by matching "4" and "seat" in
    // these state-conflict messages. The "4" check runs first, so the seat
    // messages must not contain a 4.
    expect(__('trips.errors.edit_window_closed'))->toContain('4')
        ->and(__('trips.errors.seats_exceed_capacity'))->toContain('seat')->not->toContain('4')
        ->and(__('trips.errors.seats_below_accepted'))->toContain('seat')->not->toContain('4');
});

it('returns English seat-request messages', function () {
    [, $trip] = l10nDriverTrip(['available_seats' => 1]);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $this->withHeader('Idempotency-Key', 'l10n-seats')
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id, 'seats_count' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict')
        ->assertJsonPath('error.message', 'There are not enough seats available for this number.');

    $this->withHeader('Idempotency-Key', 'l10n-missing')
        ->postJson('/v1/seat-requests', [])
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'trip_id')
        ->assertJsonPath('error.details.0.message', 'The trip ID is required.');
});

// ──────────────────────────────────────────────────────────────────
// 3. Notifications and email follow the recipient, not the requester
// ──────────────────────────────────────────────────────────────────

it('renders push notifications in the recipient language, not the triggering request language', function () {
    $sent = new ArrayObject;
    Notification::extend('fcm', fn () => new class($sent)
    {
        public function __construct(private ArrayObject $sent) {}

        public function send(object $notifiable, object $notification): void
        {
            $this->sent->append($notification->toFcm($notifiable));
        }
    });

    [, $trip] = l10nDriverTrip();
    $rider = User::factory()->create();
    $seatRequest = SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);

    // The triggering request was Turkish; the rider has no Turkish preference.
    App::setLocale('tr');
    $rider->notify(new SeatRequestAccepted($seatRequest));

    expect($sent[0]['title'])->toBe('Your request was accepted')
        ->and($sent[0]['data']['type'])->toBe('seat_request_accepted')
        // The sender's own locale is restored afterwards.
        ->and(App::getLocale())->toBe('tr');

    // A recipient whose preference is Turkish gets Turkish copy.
    App::setLocale('en');
    $turkishRider = new class extends User
    {
        public function preferredLocale(): string
        {
            return 'tr';
        }
    };
    $turkishRider->forceFill($rider->getAttributes())->exists = true;

    Notification::sendNow($turkishRider, new SeatRequestAccepted($seatRequest), ['fcm']);

    expect($sent[1]['title'])->toBe('[tr] request accepted')
        ->and($sent[1]['data']['type'])->toBe('seat_request_accepted')
        ->and(App::getLocale())->toBe('en');
});

it('renders the verification email in the recipient language', function () {
    $user = User::factory()->emailUnverified()->create();

    App::setLocale('tr');
    $email = l10nLastEmail(fn () => $user->notify(new VerifyEmail));

    expect($email->getSubject())->toBe('Confirm your email address - Yolgo')
        ->and($email->getHtmlBody())->toContain('lang="en"')
        ->and(App::getLocale())->toBe('tr');

    $turkishUser = new class extends User
    {
        public function preferredLocale(): string
        {
            return 'tr';
        }
    };
    $turkishUser->forceFill($user->getAttributes())->exists = true;

    $email = l10nLastEmail(fn () => Notification::sendNow($turkishUser, new VerifyEmail, ['mail']));

    expect($email->getSubject())->toBe('[tr] verify subject')
        ->and($email->getHtmlBody())->toContain('lang="tr"');
});

it('writes support mail for the Yolgo team in the default language whatever the visitor language', function () {
    config(['yolgo.support_email' => 'support@yolgo.test']);

    $email = l10nLastEmail(fn () => $this->withHeader('Accept-Language', 'tr')->post('/support', [
        'name' => 'Ayşe Yılmaz',
        'email' => 'ayse@example.com',
        'category' => 'account_deletion',
        'subject' => 'Hesap silme',
        'message' => 'Hesabımı ve verilerimi silmek istiyorum.',
        'website' => '',
    ])->assertRedirect('/support#support-form'));

    expect($email->getSubject())->toBe('Yolgo website | Account and data deletion: Hesap silme')
        ->and($email->getHtmlBody())->toContain('lang="en"');
});

// ──────────────────────────────────────────────────────────────────
// 4. API contract is language-neutral
// ──────────────────────────────────────────────────────────────────

it('keeps status, error codes and JSON shape identical across languages', function () {
    $shape = function (?string $language): array {
        $headers = $language === null ? [] : ['Accept-Language' => $language];
        $response = $this->postJson('/v1/auth/login', ['email' => 'bad'], $headers);

        return [
            'status' => $response->status(),
            'keys' => array_keys($response->json('error')),
            'code' => $response->json('error.code'),
            'details' => collect($response->json('error.details'))
                ->map(fn (array $d) => [array_keys($d), $d['field'], $d['code']])
                ->all(),
        ];
    };

    $english = $shape(null);

    expect($english['status'])->toBe(422)
        ->and($english['code'])->toBe('validation_error')
        ->and($shape('tr'))->toBe($english)
        ->and($shape('ar'))->toBe($english);
});

it('returns byte-identical resource data regardless of language', function () {
    [, $trip] = l10nDriverTrip(['departure_at' => now()->addDays(2)]);

    $english = $this->getJson("/v1/trips/{$trip->id}")->assertOk()->json();
    $turkish = $this->withHeader('Accept-Language', 'tr')->getJson("/v1/trips/{$trip->id}")->assertOk()->json();

    expect($turkish)->toBe($english)
        ->and($english['data']['status'])->toBe(Trip::STATUS_PUBLISHED);
});

// ──────────────────────────────────────────────────────────────────
// 5. No locale leakage between requests or queued jobs
// ──────────────────────────────────────────────────────────────────

it('does not carry a locale from one request into the next', function () {
    $this->withHeader('Accept-Language', 'tr')
        ->getJson('/v1/auth/me')
        ->assertHeader('Content-Language', 'tr')
        ->assertJsonPath('error.message', '[tr] unauthenticated');

    $this->flushHeaders()
        ->getJson('/v1/auth/me')
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('error.message', 'You need to sign in to do this.');

    // The per-request baseline itself is never mutated by setLocale().
    expect(config('app.default_locale'))->toBe('en');
});

it('starts every worker job from the default locale', function () {
    App::setLocale('tr');

    Event::dispatch(new JobProcessing('database', l10nQueuedJob()));

    expect(App::getLocale())->toBe('en');
});

it('leaves the request locale alone for sync jobs that run inside the request', function () {
    App::setLocale('tr');

    Event::dispatch(new JobProcessing('sync', l10nQueuedJob()));

    expect(App::getLocale())->toBe('tr');
});

// ──────────────────────────────────────────────────────────────────
// 6. Public website
// ──────────────────────────────────────────────────────────────────

it('serves the public website in English with a left-to-right document', function () {
    $this->get('/')
        ->assertOk()
        ->assertHeader('Content-Language', 'en')
        ->assertSee('<html lang="en" dir="ltr">', false)
        ->assertSee('<meta property="og:locale" content="en_US">', false)
        ->assertDontSee('رحّال')
        ->assertDontSee('dir="rtl"', false);
});

it('ships every English translation group as a PHP array', function () {
    $files = glob(lang_path('en/*.php'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        expect(require $file)->toBeArray();
        expect(file_get_contents($file))->not->toMatch('/\p{Arabic}/u');
    }
});
