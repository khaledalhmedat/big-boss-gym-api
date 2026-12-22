<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F15 — the internal shop (admin only).
 *
 * Money: DECIMAL with a currency (SYP | USD). Exchange rates are SYP per 1 USD.
 * Stock: quantities and average cost change ONLY by adding rows to stock_movements;
 * shop_variants keeps the running balances for fast reads. stock_movements and
 * supplier_ledger are append-only: database triggers refuse UPDATE and DELETE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_settings', function (Blueprint $table) {
            $table->id();
            $table->string('shop_name', 100);
            $table->decimal('default_rate', 14, 2); // SYP per 1 USD
            $table->timestamps();
        });
        DB::table('shop_settings')->insert(['shop_name' => 'Big Boss Shop', 'default_rate' => '13000.00', 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('shop_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('shop_categories')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('shop_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('shop_products')->restrictOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('size', 50)->nullable();
            $table->string('weight', 50)->nullable();
            $table->string('flavor', 50)->nullable();
            $table->string('color', 50)->nullable();
            $table->decimal('price', 14, 2);
            $table->string('price_currency', 3);
            $table->boolean('active')->default(true);
            // Running balances, only ever changed together with a stock_movements row.
            $table->integer('qty_sellable')->default(0);
            $table->integer('qty_defective')->default(0);
            $table->integer('qty_reserved')->default(0);
            $table->decimal('avg_cost_usd', 14, 4)->default(0);
            $table->unsignedInteger('last_seq')->default(0);
            $table->timestamps();
        });

        Schema::create('shop_variant_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('shop_variants')->cascadeOnDelete();
            $table->string('code', 64)->unique();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->unsignedInteger('seq'); // 1, 2, 3... per variant
            $table->string('type', 30)->index();
            $table->string('bucket', 20); // sellable | defective | reserved
            $table->integer('qty'); // signed: + in, - out
            $table->decimal('unit_cost_usd', 14, 4);
            $table->integer('qty_after'); // balance of that bucket after this movement
            $table->string('doc_type', 30)->nullable();
            $table->unsignedBigInteger('doc_id')->nullable();
            $table->string('doc_no', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->unique(['variant_id', 'seq']);
        });

        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->string('type', 20); // initial | periodic
            $table->string('status', 20)->default('open')->index(); // open | posted | cancelled
            $table->string('note', 500)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stocktake_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained('stocktakes')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->integer('system_qty');
            $table->integer('counted')->nullable();
            $table->string('reason', 500)->nullable();

            $table->unique(['stocktake_id', 'variant_id']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // What we owe each supplier, per currency: debit raises the debt, credit lowers it.
        Schema::create('supplier_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('date');
            $table->string('currency', 3);
            $table->string('doc_type', 20); // opening | receipt | payment
            $table->unsignedBigInteger('doc_id')->nullable();
            $table->string('doc_no', 30)->nullable();
            $table->string('description', 255)->nullable();
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('credit', 16, 2)->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supplier_id', 'currency', 'date']);
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('date');
            $table->string('currency', 3);
            $table->decimal('rate', 14, 2);
            $table->string('supplier_ref', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('open')->index(); // open | partial | received | cancelled
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('received_qty')->default(0);
            $table->decimal('unit_cost', 14, 2); // in the purchase currency
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->foreignId('purchase_id')->constrained('purchases')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('date');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('purchase_line_id')->constrained('purchase_lines')->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->unsignedInteger('qty');
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('date');
            $table->string('pay_currency', 3);
            $table->decimal('amount', 16, 2);
            $table->string('settle_currency', 3);
            $table->decimal('settled', 16, 2);
            $table->decimal('rate', 14, 2);
            $table->string('method', 20);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->timestamp('sold_at')->index();
            $table->string('currency', 3);
            $table->decimal('rate', 14, 2);
            $table->decimal('total', 16, 2);
            $table->string('method', 20);
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('completed')->index(); // completed | voided
            $table->string('void_reason', 500)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index(); // F16: sale made by delivering an order
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 14, 2); // in the sale currency
            $table->decimal('unit_cost_usd', 14, 4); // average cost when sold (for profit)
            $table->unsignedInteger('returned_qty')->default(0);
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('no', 20)->nullable()->unique();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('currency', 3);
            $table->decimal('refund_total', 16, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sale_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('shop_variants')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->string('condition', 20); // resaleable | defective
        });

        $this->appendOnly('stock_movements');
        $this->appendOnly('supplier_ledger');
    }

    /** The database itself refuses UPDATE and DELETE on these tables. */
    private function appendOnly(string $table): void
    {
        $driver = DB::getDriverName();

        foreach (['UPDATE', 'DELETE'] as $event) {
            $name = "{$table}_no_".strtolower($event);

            match ($driver) {
                'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'"),
                'sqlite' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} BEGIN SELECT RAISE(ABORT, '{$table} is append-only'); END"),
                'pgsql' => DB::unprepared("CREATE OR REPLACE FUNCTION {$name}() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION '{$table} is append-only'; END; \$\$ LANGUAGE plpgsql;
                    CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW EXECUTE FUNCTION {$name}();"),
                default => null,
            };
        }
    }

    public function down(): void
    {
        foreach (['sale_return_lines', 'sale_returns', 'sale_lines', 'sales', 'supplier_payments', 'receipt_lines', 'receipts',
            'purchase_lines', 'purchases', 'supplier_ledger', 'suppliers', 'stocktake_lines', 'stocktakes', 'stock_movements',
            'shop_variant_barcodes', 'shop_variants', 'shop_products', 'shop_categories', 'shop_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
