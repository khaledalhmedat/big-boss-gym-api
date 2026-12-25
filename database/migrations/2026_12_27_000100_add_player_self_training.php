<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Self-training (update to F08 / F09 / F13): a player may build their own program and log
| their own workouts under /me.
|
| training_programs.owner_member_id — set when a player built the program for themselves (a custom
|   program). Null for the club's programs (admins and coaches). Custom programs never appear in
|   GET /training-programs.
| workout_sessions.player_note — the player's own note on a session (coach_note stays the coach's).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_programs', function (Blueprint $table) {
            $table->foreignId('owner_member_id')->nullable()->after('active')->constrained('members')->cascadeOnDelete();
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->text('player_note')->nullable()->after('coach_note');
        });
    }

    public function down(): void
    {
        Schema::table('workout_sessions', fn (Blueprint $table) => $table->dropColumn('player_note'));
        Schema::table('training_programs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_member_id');
        });
    }
};
