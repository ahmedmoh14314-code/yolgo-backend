<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminNoteToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated note request', function () {
    $case = ModerationCase::factory()->create();
    $this->postJson("/v1/admin/cases/{$case->id}/notes", ['body' => 'hi'])->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = ModerationCase::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/notes", ['body' => 'hi'])->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = ModerationCase::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/notes", ['body' => 'hi'])->assertUnauthorized();
});

// --- add a note ------------------------------------------------------------

it('adds a note, links the author, audits, and returns it on the case detail', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create();

    $res = $this->withToken(adminNoteToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/notes", ['body' => 'بدأت التحقق من البلاغ'])
        ->assertOk();

    $res->assertJsonPath('data.notes.0.body', 'بدأت التحقق من البلاغ')
        ->assertJsonPath('data.notes.0.author.id', $admin->id);

    $this->assertDatabaseHas('moderation_case_notes', [
        'moderation_case_id' => $case->id,
        'admin_id' => $admin->id,
        'body' => 'بدأت التحقق من البلاغ',
    ]);
    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.note_added',
        'target_type' => 'moderation_case',
    ]);
});

it('rejects an empty note body (422)', function () {
    $case = ModerationCase::factory()->create();

    $this->withToken(adminNoteToken())
        ->postJson("/v1/admin/cases/{$case->id}/notes", ['body' => ''])
        ->assertStatus(422);
});
