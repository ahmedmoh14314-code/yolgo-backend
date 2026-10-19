<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional TOTP two-factor auth for admin accounts. Additive + nullable:
 * existing admins keep logging in with email + password until they enrol.
 *
 *   - two_factor_secret      : the base32 TOTP secret, stored ENCRYPTED at rest
 *                              (the model's `encrypted` cast). Set at enrolment,
 *                              still pending until confirmed.
 *   - two_factor_confirmed_at: non-null once the admin has verified a code —
 *                              this is what flips 2FA "on" for the login flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('password');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at']);
        });
    }
};
