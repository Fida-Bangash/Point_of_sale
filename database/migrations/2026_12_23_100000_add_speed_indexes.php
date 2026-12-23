<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes on the link columns. MySQL makes them by itself for a foreign key, SQLite (the desktop app) does not,
 * so lists and reports read whole tables there and got slower with every sale.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'sale_items'            => ['sale_id'],
        'sale_returns'          => ['sale_id'],
        'sale_return_items'     => ['sale_return_id'],
        'purchases'             => ['purchased_at'],
        'purchase_items'        => ['purchase_id'],
        'purchase_returns'      => ['purchase_id', 'supplier_id'],
        'purchase_return_items' => ['purchase_return_id', 'purchase_item_id'],
        'purchase_order_items'  => ['purchase_order_id'],
        'quotation_items'       => ['quotation_id'],
        'cash_movements'        => ['cash_session_id'],
        'exchanges'             => ['original_sale_id', 'new_sale_id', 'sale_return_id'],
        'products'              => ['category_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && ! $this->covered($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($column, "speed_{$table}_{$column}"));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasIndex($table, "speed_{$table}_{$column}")) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex("speed_{$table}_{$column}"));
                }
            }
        }
    }

    /** Is there already an index that starts with this column? */
    private function covered(string $table, string $column): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $i) => ($i['columns'][0] ?? null) === $column);
    }
};
