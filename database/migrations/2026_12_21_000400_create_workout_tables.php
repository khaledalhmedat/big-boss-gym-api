<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F09 — workout sessions and the sets recorded in them.
 * A session keeps a copy of the program/day names and of the day's exercises, so later
 * edits to the program do not rewrite history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('training_program_id')->nullable()->constrained('training_programs')->nullOnDelete();
            $table->foreignId('training_program_day_id')->nullable()->constrained('training_program_days')->nullOnDelete();
            $table->date('date');
            $table->string('program_name', 100);
            $table->string('day_name', 100);
            $table->json('exercises'); // copy of the day's exercises (day_exercise shape)
            $table->text('coach_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'date']);
        });

        Schema::create('performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_session_id')->constrained('workout_sessions')->cascadeOnDelete();
            // Points into the session's copy of exercises; no FK because the day may be edited later.
            $table->unsignedBigInteger('training_day_exercise_id');
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->unsignedSmallInteger('set_number');
            $table->unsignedSmallInteger('actual_reps');
            $table->decimal('actual_weight', 7, 2);
            $table->decimal('rpe', 3, 1)->nullable();
            $table->timestamps();

            $table->unique(['workout_session_id', 'training_day_exercise_id', 'set_number'], 'performances_set_unique');
            $table->index('exercise_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performances');
        Schema::dropIfExists('workout_sessions');
    }
};
