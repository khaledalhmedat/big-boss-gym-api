<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F04 — a player's subscription. price is copied from the plan when it is created. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->index();
            $table->decimal('price', 14, 2);
            $table->decimal('paid', 14, 2)->default(0);
            $table->string('status', 20)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'end_date']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('pending_payment', 'active', 'expired'))");
            DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_paid_check CHECK (paid >= 0 AND paid <= price)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
