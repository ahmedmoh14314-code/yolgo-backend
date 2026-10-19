<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

dataset('hot path composite indexes', [
    'trip feed and expiry scheduler' => ['trips', ['departure_at', 'status']],
    'driver trip history' => ['trips', ['driver_id', 'created_at']],
    'rider booking history' => ['seat_requests', ['user_id', 'created_at']],
    'notification timeline' => ['notifications', ['notifiable_type', 'notifiable_id', 'created_at']],
    'admin activity timeline' => ['admin_audit_logs', ['created_at']],
    'admin-specific audit history' => ['admin_audit_logs', ['admin_id', 'created_at', 'id']],
    'moderation queue' => ['moderation_cases', ['status', 'created_at', 'id']],
]);

it('has the measured index for :dataset', function (string $table, array $columns) {
    $hasIndex = collect(Schema::getIndexes($table))->contains(
        fn (array $index): bool => $index['columns'] === $columns
    );

    expect($hasIndex)->toBeTrue();
})->with('hot path composite indexes');
