<?php

declare(strict_types=1);

use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\User;
use App\Services\Report\ReportIntakeService;
use Illuminate\Support\Facades\Schema;

function intake(): ReportIntakeService
{
    return new ReportIntakeService;
}

// --- producing reports -----------------------------------------------------

it('records an immutable user report that feeds the given case', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();
    $subject = User::factory()->create();

    $report = intake()->record(
        case: $case,
        source: Report::SOURCE_USER,
        reporter: $reporter,
        subjectType: ModerationCase::SUBJECT_USER,
        subjectId: $subject->id,
        category: 'safety',
        reason: 'Reckless behaviour during the trip.',
    );

    $this->assertDatabaseHas('reports', [
        'id' => $report->id,
        'moderation_case_id' => $case->id,
        'source' => Report::SOURCE_USER,
        'reporter_id' => $reporter->id,
        'subject_type' => ModerationCase::SUBJECT_USER,
        'subject_id' => $subject->id,
        'category' => 'safety',
        'reason' => 'Reckless behaviour during the trip.',
    ]);
    expect($report->created_at)->not->toBeNull();
});

it('records a system report with no reporter', function () {
    $case = ModerationCase::factory()->create();

    // System signals reference a real entity; the producer foundation does not
    // verify the subject row exists (mirrors ModerationCaseService).
    $report = intake()->record(
        case: $case,
        source: Report::SOURCE_SYSTEM,
        reporter: null,
        subjectType: ModerationCase::SUBJECT_TRIP,
        subjectId: 4242,
        category: 'scam_fraud',
        reason: 'Automated signal: trip velocity anomaly.',
    );

    expect($report->source)->toBe(Report::SOURCE_SYSTEM)
        ->and($report->reporter_id)->toBeNull();
    $this->assertDatabaseHas('reports', [
        'id' => $report->id,
        'source' => 'system',
        'reporter_id' => null,
    ]);
});

// --- invariants ------------------------------------------------------------

it('rejects a user report without a reporter', function () {
    $case = ModerationCase::factory()->create();

    expect(fn () => intake()->record(
        case: $case, source: Report::SOURCE_USER, reporter: null,
        subjectType: ModerationCase::SUBJECT_USER, subjectId: 1, category: 'safety', reason: 'x',
    ))->toThrow(InvalidArgumentException::class);

    expect(Report::count())->toBe(0);
});

it('rejects a system report that names a reporter', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();

    expect(fn () => intake()->record(
        case: $case, source: Report::SOURCE_SYSTEM, reporter: $reporter,
        subjectType: ModerationCase::SUBJECT_USER, subjectId: 1, category: 'safety', reason: 'x',
    ))->toThrow(InvalidArgumentException::class);

    expect(Report::count())->toBe(0);
});

it('rejects an unknown report source', function () {
    $case = ModerationCase::factory()->create();

    expect(fn () => intake()->record(
        case: $case, source: 'admin', reporter: null,
        subjectType: ModerationCase::SUBJECT_USER, subjectId: 1, category: 'safety', reason: 'x',
    ))->toThrow(InvalidArgumentException::class);
});

it('rejects an unsupported subject type', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();

    expect(fn () => intake()->record(
        case: $case, source: Report::SOURCE_USER, reporter: $reporter,
        subjectType: 'vehicle', subjectId: 1, category: 'safety', reason: 'x',
    ))->toThrow(InvalidArgumentException::class);
});

it('rejects an unsupported category', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();

    expect(fn () => intake()->record(
        case: $case, source: Report::SOURCE_USER, reporter: $reporter,
        subjectType: ModerationCase::SUBJECT_USER, subjectId: 1, category: 'not_a_category', reason: 'x',
    ))->toThrow(InvalidArgumentException::class);
});

// --- reports feed cases ----------------------------------------------------

it('exposes the case <-> reports relationship and feeds exactly one case', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();

    $report = Report::factory()->create([
        'moderation_case_id' => $case->id,
        'reporter_id' => $reporter->id,
    ]);

    expect($report->moderationCase->is($case))->toBeTrue()
        ->and($report->reporter->is($reporter))->toBeTrue()
        ->and($case->fresh()->reports)->toHaveCount(1)
        ->and($case->fresh()->reports->first()->is($report))->toBeTrue();
});

it('allows multiple reports to feed the same case', function () {
    $case = ModerationCase::factory()->create();
    Report::factory()->count(3)->create(['moderation_case_id' => $case->id]);

    expect($case->fresh()->reports)->toHaveCount(3);
});

it('builds a system report via the factory state', function () {
    $report = Report::factory()->system()->create();

    expect($report->source)->toBe(Report::SOURCE_SYSTEM)
        ->and($report->reporter_id)->toBeNull();
});

// --- immutability ----------------------------------------------------------

it('is immutable: created_at only, no updated_at, and updates are rejected', function () {
    expect(Schema::hasColumn('reports', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('reports', 'updated_at'))->toBeFalse();

    $report = Report::factory()->create(['reason' => 'original reason']);

    expect(fn () => $report->update(['reason' => 'tampered']))
        ->toThrow(LogicException::class);

    // The row is untouched — the guard fires before any SQL write.
    expect($report->fresh()->reason)->toBe('original reason');
});
