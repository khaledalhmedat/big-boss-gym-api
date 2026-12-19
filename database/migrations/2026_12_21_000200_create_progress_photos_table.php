<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F07 — progress photos. Files live on the "public" disk; only their paths are stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 20);
            $table->string('note', 500)->nullable();
            $table->string('path');
            $table->string('thumb_path')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'date']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE progress_photos ADD CONSTRAINT progress_photos_type_check CHECK (type IN ('before', 'progress', 'after'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_photos');
    }
};
