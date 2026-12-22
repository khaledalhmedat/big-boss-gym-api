<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F12 — every notification is saved here first, then pushed to the user's devices (FCM).
 * subscription_reminders makes sure each expiry reminder is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title', 150);
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });

        Schema::create('subscription_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->string('kind', 20); // 7_days | 3_days | last_day | ended
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['subscription_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reminders');
        Schema::dropIfExists('notifications');
    }
};
