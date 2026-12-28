<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('company')->nullable();
            // Optional and not unique in the database: two office PCs may add the same supplier before they
            // sync. The app itself refuses a second supplier with the same phone.
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index('name');
            $table->index('phone');
        });

        // The supplier's account. Positive = the shop owes the supplier more, negative = the shop paid.
        // Append-only: a mistake is fixed with a new entry, never by editing an old one.
        Schema::create('supplier_ledger', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 12, 2);
            $table->string('ref_type', 30)->nullable();
            $table->uuid('ref_uuid')->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('entry_date');
            $table->timestamps();

            $table->index(['supplier_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_ledger');
        Schema::dropIfExists('suppliers');
    }
};
