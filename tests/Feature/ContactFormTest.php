<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

/*
| POST /v1/contact — authenticated contact form (emails admin). The endpoint
| had no coverage; added alongside its SubmitContactRequest extraction.
*/

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Mail::fake(); // never send a real email from a test
});

it('accepts a valid contact submission', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/contact', [
        'subject' => 'استفسار',
        'message' => 'عندي سؤال عن الرحلات.',
    ])->assertOk()
        ->assertJsonPath('data.message', 'Your message has been sent. We will get back to you soon.');
});

it('rejects a submission missing subject and message with 422', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/v1/contact', [])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');

    $fields = collect($response->json('error.details'))->pluck('field');
    expect($fields)->toContain('subject')->toContain('message');
});

it('rejects a subject longer than 200 chars with 422', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/contact', [
        'subject' => str_repeat('ا', 201),
        'message' => 'نص.',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});

it('requires authentication', function () {
    $this->postJson('/v1/contact', [
        'subject' => 'استفسار',
        'message' => 'مرحبا',
    ])->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});
