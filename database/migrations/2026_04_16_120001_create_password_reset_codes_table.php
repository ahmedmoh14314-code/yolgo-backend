<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 6-digit password-reset codes sent to the user's email.
 *
 * Not reusing Laravel's default `password_reset_tokens` table on
 * purpose — that one is keyed on email with a single token column
 * optimised for hashed URL tokens. Our flow is mobile-first with
 * short 6-digit codes, limited attempts, and explicit usage tracking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_codes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('email', 255)->index();
            $table->string('code_hash', 255);
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_codes');
    }
};
