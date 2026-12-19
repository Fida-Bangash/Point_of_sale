<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discounts and tax.
 *  - discount_rules: automatic offers (all products, a category or one product; % or Rs per unit).
 *  - customers.discount_percent: a regular customer's own discount.
 *  - shop_settings: the tax (name, rate, and whether it is added on top or already in the prices).
 *  - sales: what was given and charged, copied onto the bill so old bills never change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->string('type', 10)->default('percent');      // percent | amount (Rs off each unit)
            $table->decimal('value', 12, 2);
            $table->string('scope', 10)->default('all');         // all | category | product
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('min_quantity', 12, 3)->default(0);   // the line must have at least this many
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0)->after('credit_limit');
        });

        Schema::table('shop_settings', function (Blueprint $table) {
            $table->string('tax_name', 30)->default('GST');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->string('tax_mode', 10)->default('off');   // off | exclusive (added on top) | inclusive (in the price)
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('discount_note', 255)->nullable()->after('discount');
            $table->string('tax_name', 30)->nullable()->after('discount_note');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('tax_name');
            $table->string('tax_mode', 10)->default('off')->after('tax_rate');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('tax_mode');
        });

        // The offer given on this one line (a rule), so a return refunds what this item really cost
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0)->after('line_total');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('discount');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['discount_note', 'tax_name', 'tax_rate', 'tax_mode', 'tax_amount']);
        });
        Schema::table('shop_settings', function (Blueprint $table) {
            $table->dropColumn(['tax_name', 'tax_rate', 'tax_mode']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
        Schema::dropIfExists('discount_rules');
    }
};
