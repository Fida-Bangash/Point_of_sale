<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sub categories: a second level under a category (Food / Rice). A product, an offer or a scheme may name one. */
return new class extends Migration
{
    private const RULES = ['discount_rules', 'timed_prices', 'company_schemes'];

    public function up(): void
    {
        Schema::create('subcategories', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['category_id', 'name']);
        });

        Schema::table('products', function (Blueprint $t) {
            $t->foreignId('subcategory_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
        });

        // No foreign key here on purpose: if the sub category disappeared, an emptied column would silently
        // turn "Food / Rice" into an offer on all of Food. A stale id simply matches nothing.
        foreach (self::RULES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('subcategory_id')->nullable()->after('category_id'));
        }
    }

    public function down(): void
    {
        foreach (self::RULES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('subcategory_id'));
        }
        Schema::table('products', fn (Blueprint $t) => $t->dropConstrainedForeignId('subcategory_id'));
        Schema::dropIfExists('subcategories');
    }
};
