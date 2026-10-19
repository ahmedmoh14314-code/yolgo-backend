<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\User;

/** Admin token carrying the `admin` ability. */
function auditToken(AdminUser $admin): string
{
    return $admin->createToken('test', ['admin'])->plainTextToken;
}

/** Seed one audit row attributed to a given admin. */
function auditRow(AdminUser $admin, array $attributes = []): AdminAuditLog
{
    return AdminAuditLog::factory()->create(['admin_id' => $admin->id, ...$attributes]);
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $this->getJson('/v1/admin/audit')->assertUnauthorized();
});

it('rejects an admin token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/audit')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/audit')->assertUnauthorized();
});

it('allows both a moderator and a super_admin', function () {
    $this->withToken(auditToken(AdminUser::factory()->create()))->getJson('/v1/admin/audit')->assertOk();
    $this->withToken(auditToken(AdminUser::factory()->superAdmin()->create()))->getJson('/v1/admin/audit')->assertOk();
});

// --- ROLE SCOPING (security-critical) --------------------------------------

it('shows a moderator ONLY their own audit rows', function () {
    $me = AdminUser::factory()->create();
    $other = AdminUser::factory()->create();
    auditRow($me, ['action' => 'user.suspended']);
    auditRow($me, ['action' => 'trip.cancelled']);
    auditRow($other, ['action' => 'user.suspended']);

    $res = $this->withToken(auditToken($me))->getJson('/v1/admin/audit')->assertOk();

    expect($res->json('meta.total'))->toBe(2)
        ->and(collect($res->json('data'))->pluck('admin.id')->unique()->all())->toBe([$me->id]);
});

it('ignores an admin_id filter for a moderator (still only their own rows)', function () {
    $me = AdminUser::factory()->create();
    $other = AdminUser::factory()->create();
    auditRow($me);
    auditRow($other);

    // A moderator trying to view another admin's trail must NOT escape the
    // scope: the admin_id filter is ignored and they still see only their OWN
    // row (1), never $other's.
    $res = $this->withToken(auditToken($me))
        ->getJson('/v1/admin/audit?admin_id='.$other->id)->assertOk();

    expect($res->json('meta.total'))->toBe(1)
        ->and(collect($res->json('data'))->pluck('admin.id')->unique()->all())->toBe([$me->id]);
});

it('shows a super_admin everyone’s rows', function () {
    $a = AdminUser::factory()->superAdmin()->create();
    $b = AdminUser::factory()->create();
    auditRow($a);
    auditRow($b);
    auditRow($b);

    $res = $this->withToken(auditToken($a))->getJson('/v1/admin/audit')->assertOk();
    expect($res->json('meta.total'))->toBe(3);
});

it('lets a super_admin filter by admin_id', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    $target = AdminUser::factory()->create();
    auditRow($admin);
    auditRow($target);
    auditRow($target);

    $res = $this->withToken(auditToken($admin))
        ->getJson('/v1/admin/audit?admin_id='.$target->id)->assertOk();
    expect($res->json('meta.total'))->toBe(2)
        ->and(collect($res->json('data'))->pluck('admin.id')->unique()->all())->toBe([$target->id]);
});

// --- shape + pagination ----------------------------------------------------

it('paginates 15 per page with stable meta and the documented row shape', function () {
    $admin = AdminUser::factory()->superAdmin()->create(['first_name' => 'Root', 'last_name' => 'Admin']);
    AdminAuditLog::factory()->count(20)->create([
        'admin_id' => $admin->id,
        'metadata' => ['reason' => 'spam', 'permanent' => true],
    ]);

    $res = $this->withToken(auditToken($admin))->getJson('/v1/admin/audit')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id',
            'admin' => ['id', 'full_name'],
            'action', 'target_type', 'target_id', 'metadata', 'ip_address', 'created_at',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('meta.per_page'))->toBe(15)
        ->and($res->json('meta.total'))->toBe(20)
        ->and($res->json('data'))->toHaveCount(15)
        ->and($res->json('data.0.admin.full_name'))->toBe('Root Admin')
        ->and($res->json('data.0.metadata.reason'))->toBe('spam');

    $this->withToken(auditToken($admin))->getJson('/v1/admin/audit?page=2')
        ->assertOk()->assertJsonCount(5, 'data');
});

// --- filters ---------------------------------------------------------------

it('filters by action', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    auditRow($admin, ['action' => 'user.suspended']);
    auditRow($admin, ['action' => 'trip.cancelled']);
    auditRow($admin, ['action' => 'trip.cancelled']);

    $res = $this->withToken(auditToken($admin))
        ->getJson('/v1/admin/audit?action=trip.cancelled')->assertOk();
    expect($res->json('meta.total'))->toBe(2)
        ->and(collect($res->json('data'))->pluck('action')->unique()->all())->toBe(['trip.cancelled']);
});

it('filters by target_type', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    auditRow($admin, ['target_type' => 'user']);
    auditRow($admin, ['target_type' => 'trip']);

    $res = $this->withToken(auditToken($admin))
        ->getJson('/v1/admin/audit?target_type=trip')->assertOk();
    expect($res->json('meta.total'))->toBe(1)
        ->and($res->json('data.0.target_type'))->toBe('trip');
});

it('filters by created date range', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    auditRow($admin, ['created_at' => now()->subDays(10)]);
    auditRow($admin, ['created_at' => now()]);

    $cutoff = now()->subDays(5)->toDateString();

    $from = $this->withToken(auditToken($admin))->getJson('/v1/admin/audit?created_from='.$cutoff)->assertOk();
    expect($from->json('meta.total'))->toBe(1);

    $to = $this->withToken(auditToken($admin))->getJson('/v1/admin/audit?created_to='.$cutoff)->assertOk();
    expect($to->json('meta.total'))->toBe(1);
});

it('orders newest first by default', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    $old = auditRow($admin, ['created_at' => now()->subDays(2)]);
    $new = auditRow($admin, ['created_at' => now()]);

    $res = $this->withToken(auditToken($admin))->getJson('/v1/admin/audit')->assertOk();
    expect($res->json('data.0.id'))->toBe($new->id)
        ->and($res->json('data.1.id'))->toBe($old->id);
});

// --- validation ------------------------------------------------------------

it('returns 422 for an invalid sort or reversed date range', function () {
    $token = auditToken(AdminUser::factory()->superAdmin()->create());
    $this->withToken($token)->getJson('/v1/admin/audit?sort=metadata')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/audit?created_from=2026-02-01&created_to=2026-01-01')->assertStatus(422);
});

it('returns an empty data array when nothing matches', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    auditRow($admin, ['action' => 'user.suspended']);

    $res = $this->withToken(auditToken($admin))
        ->getJson('/v1/admin/audit?action=nonexistent.action')->assertOk();
    expect($res->json('data'))->toHaveCount(0)->and($res->json('meta.total'))->toBe(0);
});
