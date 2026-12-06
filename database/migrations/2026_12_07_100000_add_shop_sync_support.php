<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Shop-wide two-way sync.
 *
 * - is_remote: rows that arrive from another PC are flagged, so this PC's cash drawer counts only its own work.
 * - stock_movements: every stock change is a movement, shared between PCs (never a final stock number).
 * - sync_deferred: records that arrived before their parent (a sale item before its sale) wait here.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'sale_returns', 'customer_ledger', 'account_entries', 'cash_sessions'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('is_remote')->default(false));
        }

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);                       // opening | sale | return | adjustment
            $t->decimal('quantity', 12, 3);               // signed: + stock in, - stock out
            $t->string('ref_type', 30)->nullable();
            $t->uuid('ref_uuid')->nullable();
            $t->string('note', 255)->nullable();
            $t->dateTime('moved_at')->index();
            $t->timestamps();

            $t->index(['product_id', 'moved_at']);
        });

        Schema::create('sync_deferred', function (Blueprint $t) {
            $t->id();
            $t->string('table_name', 40);
            $t->uuid('uuid');
            $t->longText('payload');
            $t->unsignedInteger('tries')->default(0);
            $t->string('last_error', 255)->nullable();
            $t->timestamps();

            $t->unique(['table_name', 'uuid']);
        });

        $this->recordExistingStock();
    }

    /** Stock that already exists becomes one "opening" movement per product, so other PCs start from it. */
    private function recordExistingStock(): void
    {
        $now = now();

        foreach (DB::table('products')->where('quantity', '!=', 0)->get(['id', 'quantity']) as $product) {
            $uuid = (string) Str::uuid();

            DB::table('stock_movements')->insert([
                'uuid'       => $uuid,
                'product_id' => $product->id,
                'type'       => 'opening',
                'quantity'   => $product->quantity,
                'moved_at'   => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sync_queue')->upsert(
                [['table_name' => 'stock_movements', 'uuid' => $uuid, 'action' => 'upsert', 'tries' => 0,
                  'last_error' => null, 'created_at' => $now, 'updated_at' => $now]],
                ['table_name', 'uuid'],
                ['action', 'tries', 'last_error', 'updated_at']
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_deferred');
        Schema::dropIfExists('stock_movements');

        foreach (['sales', 'sale_returns', 'customer_ledger', 'account_entries', 'cash_sessions'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('is_remote'));
        }
    }
};
