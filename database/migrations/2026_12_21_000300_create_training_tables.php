<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F08 — exercise library, training programs (days → exercises) and which program
 * each player follows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('primary_muscle', 50)->index();
            $table->json('secondary_muscles')->nullable();
            $table->string('type', 50)->nullable();
            $table->string('equipment', 50)->nullable()->index();
            $table->text('instructions')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('training_programs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('goal', 100)->nullable();
            $table->string('level', 20);
            $table->unsignedSmallInteger('weeks')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('training_program_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_program_id')->constrained('training_programs')->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->index(['training_program_id', 'sort_order']);
        });

        Schema::create('training_day_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_program_day_id')->constrained('training_program_days')->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->unsignedSmallInteger('sets');
            $table->string('reps', 20); // text, e.g. "8-12"
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['training_program_day_id', 'sort_order']);
        });

        Schema::create('member_training_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('training_program_id')->constrained('training_programs')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('active')->default(true);
            // The program request it answered (F11), if any.
            $table->unsignedBigInteger('request_id')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'active']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE training_programs ADD CONSTRAINT training_programs_level_check CHECK (level IN ('beginner', 'intermediate', 'advanced'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_training_programs');
        Schema::dropIfExists('training_day_exercises');
        Schema::dropIfExists('training_program_days');
        Schema::dropIfExists('training_programs');
        Schema::dropIfExists('exercises');
    }
};
