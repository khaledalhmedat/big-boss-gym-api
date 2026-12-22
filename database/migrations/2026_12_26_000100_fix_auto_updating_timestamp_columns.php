<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Bug fix. On MySQL / MariaDB (explicit_defaults_for_timestamp = OFF, the XAMPP default) the first
| NOT NULL TIMESTAMP column of a table silently gets "ON UPDATE CURRENT_TIMESTAMP". These three
| columns were rewritten with the database server's local time every time their row changed:
|
|   sales.sold_at               — when the invoice number was set, and on void
|   stocktakes.started_at       — on post / cancel
|   activation_codes.expires_at — on any change to the code (so codes could expire at the wrong time)
|
| DATETIME has no such behaviour. Each value was originally "now" at creation, so it is rebuilt
| from created_at (and the 7-day activation TTL).
|
| Only MySQL / MariaDB are affected, so other engines are left alone (on SQLite, changing a
| column rebuilds the table and would drop the partial unique index on activation_codes).
*/
return new class extends Migration
{
    private const COLUMNS = [
        'sales' => 'sold_at',
        'stocktakes' => 'started_at',
        'activation_codes' => 'expires_at',
    ];

    public function up(): void
    {
        if (! $this->affected()) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dateTime($column)->change());
        }

        DB::table('sales')->whereNotNull('created_at')->update(['sold_at' => DB::raw('created_at')]);
        DB::table('stocktakes')->whereNotNull('created_at')->update(['started_at' => DB::raw('created_at')]);

        $days = (int) config('api.activation.ttl_days', 7);
        DB::table('activation_codes')->whereNotNull('created_at')->orderBy('id')->each(function ($code) use ($days) {
            DB::table('activation_codes')->where('id', $code->id)->update([
                'expires_at' => CarbonImmutable::parse($code->created_at)->addDays($days)->format('Y-m-d H:i:s'),
            ]);
        });
    }

    public function down(): void
    {
        if (! $this->affected()) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp($column)->useCurrent()->change());
        }
    }

    private function affected(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
