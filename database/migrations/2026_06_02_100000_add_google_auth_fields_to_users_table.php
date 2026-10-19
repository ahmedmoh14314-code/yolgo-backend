<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive support for Google Sign-In.
     *
     *  - google_id: the stable Google subject (`sub`). Nullable + unique —
     *    MySQL ignores NULLs for uniqueness, so the millions of password
     *    users (google_id NULL) never collide and are unaffected.
     *  - auth_provider: how the account was created ('email' | 'google').
     *    Nullable; existing rows predate it and stay NULL.
     *  - phone: relaxed to NULLABLE. Google accounts carry no phone, so a
     *    Google-created user must be insertable without one. The unique index
     *    is preserved (MySQL allows multiple NULLs), and password registration
     *    STILL requires phone at the RegisterRequest layer — only Google
     *    users get a null phone.
     *
     * Safe on existing production data: existing rows already have a phone,
     * and the two new columns default to NULL.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('google_id', 100)->nullable()->unique()->after('id');
            $table->string('auth_provider', 20)->nullable()->after('google_id');
            $table->string('phone', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'auth_provider']);
            // phone is deliberately LEFT nullable on rollback. Reverting it to
            // NOT NULL would fail (and risk data loss) if any Google-created
            // users — which have a null phone — already exist.
        });
    }
};
