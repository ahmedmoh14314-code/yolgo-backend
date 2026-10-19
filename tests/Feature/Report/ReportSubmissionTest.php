<?php

declare(strict_types=1);

use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\Trip;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lets a signed-in user report another user and opens a moderation case', function () {
    $reporter = User::factory()->create();
    $subject = User::factory()->create();
    Sanctum::actingAs($reporter);

    $this->postJson('/v1/reports', [
        'subject_type' => 'user',
        'subject_id' => $subject->id,
        'category' => 'harassment_inappropriate',
        'reason' => 'رسائل مزعجة ومتكررة.',
    ])->assertCreated()->assertJsonPath('data.status', 'received');

    $report = Report::sole();
    expect($report->source)->toBe(Report::SOURCE_USER)
        ->and($report->reporter_id)->toBe($reporter->id)
        ->and($report->subject_type)->toBe('user')
        ->and($report->subject_id)->toBe($subject->id)
        ->and($report->category)->toBe('harassment_inappropriate');

    $case = ModerationCase::sole();
    expect($case->status)->toBe(ModerationCase::STATUS_OPEN)
        ->and($case->source)->toBe(ModerationCase::SOURCE_IN_APP_REPORT)
        ->and($case->opened_by_admin_id)->toBeNull()
        ->and($case->subject_id)->toBe($subject->id)
        ->and($report->moderation_case_id)->toBe($case->id);
});

it('lets a user report a trip', function () {
    $reporter = User::factory()->create();
    $trip = Trip::factory()->create();
    Sanctum::actingAs($reporter);

    $this->postJson('/v1/reports', [
        'subject_type' => 'trip',
        'subject_id' => $trip->id,
        'category' => 'unsafe_trip',
        'reason' => 'قيادة متهورة وسرعة زائدة.',
    ])->assertCreated();

    expect(Report::sole()->subject_type)->toBe('trip')
        ->and(ModerationCase::sole()->subject_type)->toBe('trip');
});

it('aggregates a second report of the same subject+category into the same case', function () {
    $subject = User::factory()->create();
    $payload = ['subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'safety', 'reason' => 'سلوك خطير.'];

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/v1/reports', $payload)->assertCreated();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/v1/reports', $payload)->assertCreated();

    expect(Report::count())->toBe(2)
        ->and(ModerationCase::count())->toBe(1);
});

it('opens a separate case for a different category against the same subject', function () {
    $subject = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/reports', ['subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'safety', 'reason' => 'أ'])->assertCreated();
    $this->postJson('/v1/reports', ['subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'scam_fraud', 'reason' => 'ب'])->assertCreated();

    expect(ModerationCase::count())->toBe(2);
});

it('does not re-absorb a report into a resolved case — it opens a fresh one', function () {
    $subject = User::factory()->create();
    $payload = ['subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'safety', 'reason' => 'ج'];

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/v1/reports', $payload)->assertCreated();

    // status is a controlled (non-fillable) field — set it directly.
    $case = ModerationCase::sole();
    $case->status = ModerationCase::STATUS_RESOLVED;
    $case->save();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/v1/reports', $payload)->assertCreated();

    expect(ModerationCase::count())->toBe(2);
});

it('rejects a self-report', function () {
    $reporter = User::factory()->create();
    Sanctum::actingAs($reporter);

    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => $reporter->id, 'category' => 'other', 'reason' => 'x',
    ])->assertStatus(422);

    expect(Report::count())->toBe(0)->and(ModerationCase::count())->toBe(0);
});

it('rejects an unknown category', function () {
    $subject = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'not_a_category', 'reason' => 'x',
    ])->assertStatus(422);
});

it('rejects a missing reason', function () {
    $subject = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'other',
    ])->assertStatus(422);
});

it('rejects a report against a non-existent subject', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => 999999, 'category' => 'other', 'reason' => 'x',
    ])->assertStatus(422);

    expect(Report::count())->toBe(0);
});

it('blocks a suspended user from filing a report', function () {
    $reporter = User::factory()->create(['suspended_at' => now()]);
    $subject = User::factory()->create();
    Sanctum::actingAs($reporter);

    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => $subject->id, 'category' => 'other', 'reason' => 'x',
    ])->assertForbidden();

    expect(Report::count())->toBe(0);
});

it('requires authentication', function () {
    $this->postJson('/v1/reports', [
        'subject_type' => 'user', 'subject_id' => 1, 'category' => 'other', 'reason' => 'x',
    ])->assertUnauthorized();
});
