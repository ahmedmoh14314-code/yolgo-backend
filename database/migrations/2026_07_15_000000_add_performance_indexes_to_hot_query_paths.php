<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->index(['departure_at', 'status'], 'trips_departure_status_index');
            $table->index(['driver_id', 'created_at'], 'trips_driver_created_index');
        });

        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->index(['user_id', 'created_at'], 'seat_requests_user_created_index');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(
                ['notifiable_type', 'notifiable_id', 'created_at'],
                'notifications_notifiable_created_index',
            );
        });

        Schema::table('admin_audit_logs', function (Blueprint $table): void {
            $table->index('created_at', 'admin_audit_logs_created_index');
            $table->index(
                ['admin_id', 'created_at', 'id'],
                'admin_audit_logs_admin_created_id_index',
            );
        });

        Schema::table('moderation_cases', function (Blueprint $table): void {
            $table->index(
                ['status', 'created_at', 'id'],
                'moderation_cases_status_created_id_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('moderation_cases', function (Blueprint $table): void {
            $table->dropIndex('moderation_cases_status_created_id_index');
        });

        $hasStandaloneAdminIndex = collect(Schema::getIndexes('admin_audit_logs'))->contains(
            fn (array $index): bool => $index['name'] !== 'admin_audit_logs_admin_created_id_index'
                && ($index['columns'][0] ?? null) === 'admin_id'
        );

        if (! $hasStandaloneAdminIndex) {
            Schema::table('admin_audit_logs', function (Blueprint $table): void {
                $table->index('admin_id', 'admin_audit_logs_admin_id_foreign');
            });
        }

        Schema::table('admin_audit_logs', function (Blueprint $table): void {
            $table->dropIndex('admin_audit_logs_admin_created_id_index');
            $table->dropIndex('admin_audit_logs_created_index');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_created_index');
        });

        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->dropIndex('seat_requests_user_created_index');
        });

        Schema::table('trips', function (Blueprint $table): void {
            $table->dropIndex('trips_driver_created_index');
            $table->dropIndex('trips_departure_status_index');
        });
    }
};
