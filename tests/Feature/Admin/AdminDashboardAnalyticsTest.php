<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

function dashToken(): string
{
    return AdminUser::factory()->create()->createToken('test', ['admin'])->plainTextToken;
}

/** Seed one audit row directly (no factory dependency) with a chosen timestamp. */
function dashAudit(AdminUser $admin, string $action = 'user.suspended', ?DateTimeInterface $at = null): AdminAuditLog
{
    return AdminAuditLog::create([
        'admin_id' => $admin->id,
        'action' => $action,
        'target_type' => 'user',
        'target_id' => 1,
        'metadata' => null,
        'ip_address' => '127.0.0.1',
        'created_at' => $at ?? now(),
    ]);
}

/** Force an active/lapsed suspension on a user (suspension columns aren't fillable). */
function suspendUserRow(?DateTimeInterface $until): User
{
    return tap(User::factory()->create(), function (User $u) use ($until): void {
        $u->forceFill(['suspended_at' => now()->subDay(), 'suspended_until' => $until, 'suspension_reason' => 'x'])->save();
    });
}

// --- cases ------------------------------------------------------------------

it('reports open / investigating case counts and a full status breakdown', function () {
    ModerationCase::factory()->count(2)->create(['status' => ModerationCase::STATUS_OPEN]);
    ModerationCase::factory()->create(['status' => ModerationCase::STATUS_INVESTIGATING]);
    ModerationCase::factory()->count(3)->create(['status' => ModerationCase::STATUS_RESOLVED]);
    ModerationCase::factory()->create(['status' => ModerationCase::STATUS_DISMISSED]);

    $res = $this->withToken(dashToken())->getJson('/v1/admin/dashboard/stats')->assertOk();

    $res->assertJsonPath('data.open_cases', 2)
        ->assertJsonPath('data.investigating_cases', 1)
        ->assertJsonPath('data.cases_by_status.open', 2)
        ->assertJsonPath('data.cases_by_status.investigating', 1)
        ->assertJsonPath('data.cases_by_status.resolved', 3)
        ->assertJsonPath('data.cases_by_status.dismissed', 1);
});

it('reports zeroed case counts when there are no cases', function () {
    $res = $this->withToken(dashToken())->getJson('/v1/admin/dashboard/stats')->assertOk();
    $res->assertJsonPath('data.open_cases', 0)
        ->assertJsonPath('data.cases_by_status.resolved', 0);
});

// --- suspended users (isSuspended semantics) -------------------------------

it('counts only ACTIVE suspensions (permanent or not-yet-expired)', function () {
    suspendUserRow(null);                 // permanent  -> counted
    suspendUserRow(now()->addDays(3));    // future temp -> counted
    suspendUserRow(now()->subDay());      // lapsed temp -> NOT counted
    User::factory()->create();            // never suspended -> NOT counted

    $res = $this->withToken(dashToken())->getJson('/v1/admin/dashboard/stats')->assertOk();
    $res->assertJsonPath('data.suspended_users', 2);
});

// --- admin activity, last 14 days ------------------------------------------

it('returns a 14-day, zero-filled, chronological admin-activity series', function () {
    $admin = AdminUser::factory()->create();
    dashAudit($admin, 'user.suspended', now());            // today: 2
    dashAudit($admin, 'trip.cancelled', now());
    dashAudit($admin, 'user.suspended', now()->subDays(3)); // 3 days ago: 1
    dashAudit($admin, 'user.suspended', now()->subDays(20)); // outside the window

    $res = $this->withToken($admin->createToken('t', ['admin'])->plainTextToken)
        ->getJson('/v1/admin/dashboard/stats')->assertOk();

    $series = $res->json('data.actions_last_14_days');
    expect($series)->toHaveCount(14);

    // Oldest -> newest, each entry {date, count}.
    expect($series[0])->toHaveKeys(['date', 'count']);
    expect($series[13]['date'])->toBe(today()->toDateString())
        ->and($series[13]['count'])->toBe(2);

    $threeAgo = today()->subDays(3)->toDateString();
    $entry = collect($series)->firstWhere('date', $threeAgo);
    expect($entry['count'])->toBe(1);

    // A day with no activity is present with count 0 (zero-filled).
    $twoAgo = today()->subDays(2)->toDateString();
    expect(collect($series)->firstWhere('date', $twoAgo)['count'])->toBe(0);

    // The 20-day-old row is excluded from the 14-day total.
    expect(collect($series)->sum('count'))->toBe(3);
});

// --- recent actions ---------------------------------------------------------

it('returns the most recent admin actions (newest first, capped, shaped)', function () {
    $admin = AdminUser::factory()->create(['first_name' => 'Root', 'last_name' => 'Admin']);
    for ($i = 0; $i < 10; $i++) {
        dashAudit($admin, 'user.suspended', now()->subMinutes(10 - $i));
    }
    $newest = dashAudit($admin, 'admin.created', now());

    $res = $this->withToken($admin->createToken('t', ['admin'])->plainTextToken)
        ->getJson('/v1/admin/dashboard/stats')->assertOk();

    $recent = $res->json('data.recent_actions');
    expect($recent)->toHaveCount(8);                 // capped
    expect($recent[0]['id'])->toBe($newest->id)      // newest first
        ->and($recent[0]['action'])->toBe('admin.created')
        ->and($recent[0]['admin_full_name'])->toBe('Root Admin');
    expect($recent[0])->toHaveKeys(['id', 'admin_full_name', 'action', 'target_type', 'target_id', 'created_at']);
});

it('returns an empty recent-actions list when there are none', function () {
    $res = $this->withToken(dashToken())->getJson('/v1/admin/dashboard/stats')->assertOk();
    expect($res->json('data.recent_actions'))->toBe([]);
});

// --- backward compatibility -------------------------------------------------

it('still returns the original top-line counts', function () {
    $res = $this->withToken(dashToken())->getJson('/v1/admin/dashboard/stats')->assertOk();
    $res->assertJsonStructure([
        'data' => [
            'users_count', 'drivers_count', 'riders_count', 'active_trips_count', 'trips_today_count',
            'open_cases', 'investigating_cases', 'suspended_users',
            'cases_by_status' => ['open', 'investigating', 'resolved', 'dismissed'],
            'actions_last_14_days', 'recent_actions',
        ],
    ]);
});
