<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 30)->nullable()->unique();   // till | bank | easypaisa | jazzcash for the defaults
            $table->string('name', 100)->unique();
            $table->string('type', 10);                          // cash | bank | wallet
            $table->string('methods', 100)->nullable();          // payment methods that land here, e.g. "card,bank"
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->dateTime('opening_date');                    // flows before this moment are ignored
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('account_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('money_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                          // transfer_in | transfer_out | expense | adjustment
            $table->decimal('amount', 12, 2);                    // signed: + in, - out
            $table->uuid('transfer_uuid')->nullable()->index();  // links the two sides of one transfer
            $table->string('category', 100)->nullable();         // expenses only
            $table->string('note', 255)->nullable();
            $table->dateTime('entry_date');
            $table->timestamps();

            $table->index(['money_account_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_entries');
        Schema::dropIfExists('money_accounts');
    }
};
