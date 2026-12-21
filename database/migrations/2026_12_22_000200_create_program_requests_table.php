<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F11 — a player asks for a training or nutrition program. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('goal', 200)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'type', 'status']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE program_requests ADD CONSTRAINT program_requests_type_check CHECK (type IN ('training', 'nutrition'))");
            DB::statement("ALTER TABLE program_requests ADD CONSTRAINT program_requests_status_check CHECK (status IN ('pending', 'rejected', 'fulfilled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('program_requests');
    }
};
