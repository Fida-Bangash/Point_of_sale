<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('opened_at')->index();
            $table->dateTime('closed_at')->nullable()->index();
            $table->string('status', 10)->default('open')->index();

            // 1 while the drawer is open, NULL once closed. The unique index guarantees
            // that the database itself never holds two open drawers at the same time.
            $table->unsignedTinyInteger('open_marker')->nullable()->unique();

            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->string('opening_note', 500)->nullable();

            // Snapshot written when the day is closed (never recalculated afterwards).
            $table->decimal('cash_sales', 12, 2)->default(0);
            $table->decimal('customer_payments', 12, 2)->default(0);
            $table->decimal('payments_reversed', 12, 2)->default(0);
            $table->decimal('cash_refunds', 12, 2)->default(0);
            $table->decimal('cash_in', 12, 2)->default(0);
            $table->decimal('cash_out', 12, 2)->default(0);
            $table->decimal('expected_cash', 12, 2)->default(0);
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable(); // counted - expected (negative = short)
            $table->string('closing_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 3);                 // in | out
            $table->decimal('amount', 12, 2);
            $table->string('reason', 255);
            $table->dateTime('moved_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};