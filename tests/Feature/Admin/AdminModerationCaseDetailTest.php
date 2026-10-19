<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminCaseDetailToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $case = ModerationCase::factory()->create();
    $this->getJson('/v1/admin/cases/'.$case->id)->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = ModerationCase::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/cases/'.$case->id)->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = ModerationCase::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/cases/'.$case->id)->assertUnauthorized();
});

// --- detail shape ----------------------------------------------------------

it('returns one case with the full detail shape', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create([
        'category' => 'safety',
        'status' => ModerationCase::STATUS_OPEN,
        'opened_by_admin_id' => $admin->id,
    ]);

    $res = $this->withToken(adminCaseDetailToken())->getJson('/v1/admin/cases/'.$case->id)->assertOk();

    $res->assertJsonStructure([
        'data' => [
            'id', 'status', 'category', 'source',
            'subject_type', 'subject_id', 'summary',
            'opened_by' => ['id', 'full_name'],
            'created_at', 'updated_at',
        ],
    ]);
    $res->assertJsonPath('data.id', $case->id)
        ->assertJsonPath('data.category', 'safety')
        ->assertJsonPath('data.opened_by.id', $admin->id);
});

it('returns the full untruncated summary (unlike the list row)', function () {
    $long = str_repeat('x', 300);
    $case = ModerationCase::factory()->create(['summary' => $long]);

    $res = $this->withToken(adminCaseDetailToken())->getJson('/v1/admin/cases/'.$case->id)->assertOk();
    expect($res->json('data.summary'))->toBe($long);
});

// --- 404 -------------------------------------------------------------------

it('404s for a missing case', function () {
    $this->withToken(adminCaseDetailToken())->getJson('/v1/admin/cases/999999')->assertNotFound();
});
