<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activation_codes', function (Blueprint $table) {
            $table->id();
            // The code is bound to the account, hence to the account's phone.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // HMAC-SHA256 of the code; the plain code is never stored.
            $table->char('code_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'used_at', 'revoked_at']);
        });

        // "One live code per user" is guaranteed by ActivationCodeService, which locks the user row
        // while issuing. Where the engine supports partial indexes it is also enforced by the DB
        // (MySQL/MariaDB do not support them).
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX activation_codes_one_live_per_user ON activation_codes (user_id) WHERE used_at IS NULL AND revoked_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activation_codes');
    }
};
