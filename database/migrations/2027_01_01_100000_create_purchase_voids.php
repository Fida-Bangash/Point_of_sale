<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correcting a purchase. The wrong purchase stays as it was written; a "void" says that it no longer counts,
 * why, and which purchase took its place (none when it was cancelled).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_voids', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('purchase_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('replaced_by_id')->nullable()->index()->constrained('purchases')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 200);
            $table->dateTime('voided_at');
            $table->timestamps();
        });

        // Copied from the void on every PC, so that lists and reports can leave these purchases out quickly
        Schema::table('purchases', function (Blueprint $table) {
            $table->dateTime('voided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn('voided_at'));
        Schema::dropIfExists('purchase_voids');
    }
};
