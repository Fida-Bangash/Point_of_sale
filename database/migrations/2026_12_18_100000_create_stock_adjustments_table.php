<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock taken out or put back by hand: damaged, expired, lost, used in the shop, a stock count ...
 * The stock change itself is a stock movement (type adjustment); this row says why and what it cost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('adjustment_no', 40)->index();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->decimal('quantity', 12, 3);                  // + added, - taken out
            $table->decimal('unit_cost', 12, 2)->default(0);     // the product's purchase price at the time
            $table->decimal('value', 12, 2)->default(0);         // quantity x unit_cost (negative = a loss)
            $table->string('reason', 20)->default('other');
            $table->string('note', 500)->nullable();
            $table->dateTime('adjusted_at');
            $table->timestamps();

            $table->index(['product_id', 'adjusted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
