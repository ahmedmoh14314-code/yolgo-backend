<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin panel accounts — deliberately a SEPARATE table from `users`, not a
 * `role` column on it. An admin is never a rider/driver, and a compromised
 * mobile auth flow can never escalate into the admin surface (the `admin`
 * Sanctum guard resolves tokens against this provider only). Additive and
 * reversible; touches no existing table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email')->unique();
            $table->string('password');

            // super_admin | moderator (App\Models\AdminUser::ROLES).
            $table->string('role', 20)->index();

            // Soft on/off switch — disable an admin without deleting the row
            // (preserves their admin_audit_logs FK + history).
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_users');
    }
};
