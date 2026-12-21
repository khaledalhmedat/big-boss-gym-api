<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F10 — foods, nutrition plans (meals → foods) and which plan each player follows.
 * Totals are never stored: they are calculated from food values × quantity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('unit', 30); // e.g. "100 g", "piece"
            // Values for ONE unit.
            $table->decimal('calories', 8, 2);
            $table->decimal('protein', 8, 2);
            $table->decimal('carbs', 8, 2);
            $table->decimal('fat', 8, 2);
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('nutrition_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('goal', 100)->nullable();
            $table->unsignedInteger('calories')->nullable(); // daily target
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('nutrition_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_id')->constrained('nutrition_plans')->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->index(['nutrition_plan_id', 'sort_order']);
        });

        Schema::create('nutrition_meal_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_meal_id')->constrained('nutrition_meals')->cascadeOnDelete();
            $table->foreignId('food_id')->constrained('foods')->restrictOnDelete();
            $table->decimal('quantity', 8, 2);
            $table->timestamps();
        });

        Schema::create('member_nutrition_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('nutrition_plan_id')->constrained('nutrition_plans')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('request_id')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_nutrition_plans');
        Schema::dropIfExists('nutrition_meal_foods');
        Schema::dropIfExists('nutrition_meals');
        Schema::dropIfExists('nutrition_plans');
        Schema::dropIfExists('foods');
    }
};
