<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Denormalized snapshot of the phone at issue time, so a later
            // phone change on the user row doesn't retroactively associate
            // an old OTP with a new number.
            $table->string('phone', 16);
            // Bcrypt hash of the plaintext code. Plaintext is NEVER stored.
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // Lookup: "active (unconsumed) OTP for this user".
            $table->index(['user_id', 'consumed_at']);
            // Sweep / cleanup by expiry.
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
