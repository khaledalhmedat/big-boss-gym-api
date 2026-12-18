<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gym players. Created here because coaches (F02) need to count, list and move their
 * players; the player endpoints themselves come with F03.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            // The player's login account (role = player). Null only if the account was removed.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            // The coach is a user with role = coach.
            $table->foreignId('coach_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('phone', 20)->unique();
            $table->date('join_date');
            $table->string('status', 20)->default('active')->index();
            $table->string('account_status', 20)->default('pending')->index();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE members ADD CONSTRAINT members_status_check CHECK (status IN ('active', 'frozen'))");
            DB::statement("ALTER TABLE members ADD CONSTRAINT members_account_status_check CHECK (account_status IN ('pending', 'active'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
