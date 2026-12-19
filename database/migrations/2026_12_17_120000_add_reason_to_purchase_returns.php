<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why goods went back to the supplier: damaged, extra, wrong_item, expired or other. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_returns', function (Blueprint $t) {
            $t->string('reason', 20)->default('other')->after('money_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_returns', function (Blueprint $t) {
            $t->dropColumn('reason');
        });
    }
};
