<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminReportsToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

it('returns a case\'s reports on the detail (user + system sources)', function () {
    $case = ModerationCase::factory()->create();
    $reporter = User::factory()->create();

    Report::factory()->create([
        'moderation_case_id' => $case->id,
        'source' => Report::SOURCE_USER,
        'reporter_id' => $reporter->id,
        'category' => 'safety',
        'reason' => 'سياقة متهورة',
    ]);
    Report::factory()->system()->create([
        'moderation_case_id' => $case->id,
        'category' => 'scam_fraud',
        'reason' => 'إشارة آلية',
    ]);

    $res = $this->withToken(adminReportsToken())
        ->getJson("/v1/admin/cases/{$case->id}")
        ->assertOk();

    $res->assertJsonCount(2, 'data.reports')
        ->assertJsonPath('data.reports.0.reason', 'سياقة متهورة')
        ->assertJsonPath('data.reports.0.source', 'user')
        ->assertJsonPath('data.reports.0.reporter.id', $reporter->id)
        ->assertJsonPath('data.reports.1.source', 'system')
        ->assertJsonPath('data.reports.1.reporter', null);
});

it('returns an empty reports array when a case has none', function () {
    $case = ModerationCase::factory()->create();

    $this->withToken(adminReportsToken())
        ->getJson("/v1/admin/cases/{$case->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data.reports');
});
