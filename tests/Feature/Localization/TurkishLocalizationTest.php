<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\SeatRequestAccepted;
use App\Notifications\SeatRequestCreated;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/*
| Turkish is a complete second language: API copy follows Accept-Language,
| and notifications/emails follow each RECIPIENT's stored preference
| (users.locale), never the language of whoever triggered them.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Captures FCM payloads by replacing the channel with an in-memory one.
 */
function captureFcm(): ArrayObject
{
    $sent = new ArrayObject;
    Notification::extend('fcm', fn () => new class($sent)
    {
        public function __construct(private ArrayObject $sent) {}

        public function send(object $notifiable, object $notification): void
        {
            $this->sent->append(['to' => $notifiable->id, 'payload' => $notification->toFcm($notifiable)]);
        }
    });

    return $sent;
}

function trTrip(User $driver): Trip
{
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);

    return Trip::factory()->create([
        'driver_id' => $driver->id,
        'origin_city' => 'istanbul',
        'destination_city' => 'sanliurfa',
        'status' => Trip::STATUS_PUBLISHED,
        'available_seats' => 3,
        'departure_at' => now()->addDays(2),
    ]);
}

it('enables English and Turkish by default', function () {
    expect(config('app.supported_locales'))->toBe(['en', 'tr'])
        ->and(config('app.default_locale'))->toBe('en');
});

it('serves API errors in Turkish when the client asks for Turkish', function () {
    $this->withHeader('Accept-Language', 'tr-TR')
        ->postJson('/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Language', 'tr')
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonPath('error.message', 'Gönderilen veriler geçersiz.');

    $this->withHeader('Accept-Language', 'tr')
        ->getJson('/v1/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonPath('error.message', 'Bu işlem için giriş yapmanız gerekiyor.');
});

it('translates framework validation rules too', function () {
    $response = $this->withHeader('Accept-Language', 'tr')
        ->postJson('/v1/auth/login', ['email' => 'a@b.co', 'password' => ['x']])
        ->assertStatus(422);

    $password = collect($response->json('error.details'))->firstWhere('field', 'password');
    expect($password['message'])->not->toBe('The password field must be a string.')
        ->and($password['message'])->toMatch('/\p{L}/u');
});

it('localizes province names in Turkish responses with Turkish letters', function () {
    $trip = trTrip(User::factory()->driver()->create());

    $this->withHeader('Accept-Language', 'tr')
        ->getJson("/v1/trips/{$trip->id}")
        ->assertOk()
        ->assertJsonPath('data.origin_city', 'istanbul')
        ->assertJsonPath('data.origin_city_name', 'İstanbul')
        ->assertJsonPath('data.destination_city_name', 'Şanlıurfa')
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.currency', 'TRY');
});

it('stores a supported language preference and rejects others', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['locale' => 'tr'])
        ->assertOk()
        ->assertJsonPath('data.user.locale', 'tr');
    expect($user->fresh()->locale)->toBe('tr')
        ->and($user->fresh()->preferredLocale())->toBe('tr');

    $this->patchJson('/v1/auth/me', ['locale' => 'ar'])->assertStatus(422);

    $this->patchJson('/v1/auth/me', ['locale' => null])->assertOk();
    expect($user->fresh()->preferredLocale())->toBe('en');
});

it('falls back to the default when a stored language is no longer offered', function () {
    $user = User::factory()->create(['locale' => 'tr']);
    config(['app.supported_locales' => ['en']]);

    expect($user->preferredLocale())->toBe('en');
});

it('notifies each participant in their own language', function () {
    $sent = captureFcm();

    $driver = User::factory()->driver()->create(['first_name' => 'Mehmet', 'locale' => 'tr']);
    $rider = User::factory()->create(['first_name' => 'Emily', 'locale' => 'en']);
    $trip = trTrip($driver);
    $request = SeatRequest::factory()->create([
        'trip_id' => $trip->id,
        'user_id' => $rider->id,
        'status' => SeatRequest::STATUS_ACCEPTED,
    ]);

    // Triggered from an English-language request context.
    App::setLocale('en');
    $driver->notify(new SeatRequestCreated($request));
    // Triggered from a Turkish-language request context.
    App::setLocale('tr');
    $rider->notify(new SeatRequestAccepted($request));

    $byRecipient = collect($sent)->keyBy('to');

    expect($byRecipient[$driver->id]['payload']['title'])->toBe(__('notifications.seat_request_created.title', [], 'tr'))
        ->and($byRecipient[$driver->id]['payload']['body'])->toBe('Yolcu Emily yolculuğunuza katılmak istiyor.')
        ->and($byRecipient[$rider->id]['payload']['title'])->toBe('Your request was accepted')
        ->and($byRecipient[$rider->id]['payload']['body'])->toBe('Mehmet accepted your booking request.')
        // Machine-readable payload is identical whatever the language.
        ->and($byRecipient[$driver->id]['payload']['data']['type'])->toBe('seat_request_created')
        ->and($byRecipient[$rider->id]['payload']['data']['type'])->toBe('seat_request_accepted');
});

it('sends the verification email in the recipient language', function () {
    config(['mail.default' => 'array']);
    $transport = Mail::mailer('array')->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(ArrayTransport::class);

    $turkish = User::factory()->emailUnverified()->create(['locale' => 'tr']);
    $transport->flush();
    $turkish->notify(new VerifyEmail);
    $email = $transport->messages()->last()->getOriginalMessage();

    expect($email->getSubject())->toBe('E-posta adresinizi doğrulayın - Yolgo')
        ->and($email->getHtmlBody())->toContain('lang="tr"');
});

it('never changes stored data or status values when the language changes', function () {
    $driver = User::factory()->driver()->create();
    $trip = trTrip($driver);
    $rider = User::factory()->create();
    Sanctum::actingAs($rider);

    $created = $this->withHeaders(['Accept-Language' => 'tr', 'Idempotency-Key' => 'tr-req'])
        ->postJson('/v1/seat-requests', ['trip_id' => $trip->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    expect(SeatRequest::find($created->json('data.id'))->status)->toBe('pending')
        ->and($trip->fresh()->origin_city)->toBe('istanbul');
});

it('ships a Turkish file for every English translation group', function () {
    foreach (glob(lang_path('en/*.php')) as $file) {
        expect(lang_path('tr/'.basename($file)))->toBeFile();
    }
});
