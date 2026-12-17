<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // An FCM token identifies one app install, so it belongs to one user at a time.
            $table->string('token', 512)->unique();
            $table->string('platform', 10);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        // CHECK constraints are enforced by PostgreSQL, MySQL 8.0.16+ and MariaDB 10.2+.
        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_platform_check CHECK (platform IN ('android', 'ios', 'web'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
