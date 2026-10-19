<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;

it('records an admin action with metadata and ip', function () {
    $admin = AdminUser::factory()->create();
    $user = User::factory()->create();

    app(AdminAuditLogger::class)->record(
        $admin,
        'user.suspended',
        'user',
        $user->id,
        ['reason' => 'spam'],
        '203.0.113.7',
    );

    $row = AdminAuditLog::firstOrFail();

    expect((int) $row->admin_id)->toBe($admin->id)
        ->and($row->action)->toBe('user.suspended')
        ->and($row->target_type)->toBe('user')
        ->and((int) $row->target_id)->toBe($user->id)
        ->and($row->metadata)->toBe(['reason' => 'spam'])
        ->and($row->ip_address)->toBe('203.0.113.7');
});

it('stores null metadata when none is given', function () {
    $admin = AdminUser::factory()->create();

    app(AdminAuditLogger::class)->record($admin, 'trip.cancelled', 'trip', 5);

    expect(AdminAuditLog::firstOrFail()->metadata)->toBeNull();
});
