<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\Trip;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminCaseListToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $this->getJson('/v1/admin/cases')->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/cases')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/cases')->assertUnauthorized();
});

it('allows a moderator and a super_admin', function () {
    $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases')->assertOk();
    $this->withToken(adminCaseListToken(AdminUser::factory()->superAdmin()->create()))
        ->getJson('/v1/admin/cases')->assertOk();
});

// --- pagination + light row shape ------------------------------------------

it('paginates 15 per page with stable meta and a light row shape', function () {
    ModerationCase::factory()->count(20)->create();

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id', 'status', 'category', 'source',
            'subject_type', 'subject_id', 'summary', 'opened_by', 'created_at',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('meta.per_page'))->toBe(15)
        ->and($res->json('meta.total'))->toBe(20)
        ->and($res->json('data'))->toHaveCount(15);

    $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?page=2')
        ->assertOk()->assertJsonCount(5, 'data');
});

// --- filters ---------------------------------------------------------------

it('filters by status', function () {
    ModerationCase::factory()->count(2)->create(['status' => ModerationCase::STATUS_OPEN]);
    ModerationCase::factory()->create(['status' => ModerationCase::STATUS_RESOLVED]);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?status=open')->assertOk();
    expect($res->json('meta.total'))->toBe(2);
});

it('filters by category', function () {
    ModerationCase::factory()->create(['category' => 'safety']);
    ModerationCase::factory()->create(['category' => 'other']);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?category=safety')->assertOk();
    expect($res->json('meta.total'))->toBe(1)
        ->and($res->json('data.0.category'))->toBe('safety');
});

it('filters by source', function () {
    ModerationCase::factory()->create(['source' => ModerationCase::SOURCE_SUPPORT_EMAIL]);
    ModerationCase::factory()->create(['source' => ModerationCase::SOURCE_PROACTIVE]);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?source=support_email')->assertOk();
    expect($res->json('meta.total'))->toBe(1);
});

it('filters by subject_type and subject_id', function () {
    $user = User::factory()->create();
    $trip = Trip::factory()->create();
    ModerationCase::factory()->create(['subject_type' => 'user', 'subject_id' => $user->id]);
    ModerationCase::factory()->create(['subject_type' => 'trip', 'subject_id' => $trip->id]);

    $byType = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?subject_type=trip')->assertOk();
    expect($byType->json('meta.total'))->toBe(1)
        ->and($byType->json('data.0.subject_type'))->toBe('trip');

    $byId = $this->withToken(adminCaseListToken())
        ->getJson('/v1/admin/cases?subject_type=user&subject_id='.$user->id)->assertOk();
    expect($byId->json('meta.total'))->toBe(1)
        ->and($byId->json('data.0.subject_id'))->toBe($user->id);
});

it('filters by created date range', function () {
    $old = ModerationCase::factory()->create(['created_at' => now()->subDays(10)]);
    $new = ModerationCase::factory()->create();
    $cutoff = now()->subDays(5)->toDateString();

    $from = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?created_from='.$cutoff)->assertOk();
    expect(collect($from->json('data'))->pluck('id')->all())->toContain($new->id)->not->toContain($old->id);
});

// --- search ----------------------------------------------------------------

it('searches the summary (case-insensitive)', function () {
    ModerationCase::factory()->create(['summary' => 'Driver was speeding dangerously']);
    ModerationCase::factory()->create(['summary' => 'Payment dispute over the fare']);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?q=SPEEDING')->assertOk();
    expect($res->json('meta.total'))->toBe(1);
});

it('escapes % so a wildcard search does not match everyone', function () {
    ModerationCase::factory()->count(3)->create(['summary' => 'ordinary case summary']);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?q=%25')->assertOk();
    expect($res->json('data'))->toHaveCount(0);
});

// --- validation + empty ----------------------------------------------------

it('422s on bad filters or a non-whitelisted sort', function () {
    $token = adminCaseListToken();
    $this->withToken($token)->getJson('/v1/admin/cases?status=banana')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/cases?sort=summary')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/cases?created_from=2026-02-01&created_to=2026-01-01')->assertStatus(422);
});

it('returns an empty data array when nothing matches', function () {
    ModerationCase::factory()->count(2)->create(['status' => ModerationCase::STATUS_OPEN]);

    $res = $this->withToken(adminCaseListToken())->getJson('/v1/admin/cases?status=dismissed')->assertOk();
    expect($res->json('data'))->toHaveCount(0)->and($res->json('meta.total'))->toBe(0);
});
