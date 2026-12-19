<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who changed what: one row per change, copied to every PC (append-only). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 255)->nullable();       // kept, so the log still reads well if the user is removed
            $table->string('action', 30);                       // created | updated | deleted | login | logout | ...
            $table->string('subject_type', 40)->nullable();     // product, customer, sale, ...
            $table->uuid('subject_uuid')->nullable();
            $table->string('subject_label', 255)->nullable();   // "Rice 5kg", "INV-A-20261218-0001"
            $table->text('details')->nullable();                // JSON: {"selling_price": ["1000", "1050"]}
            $table->string('device', 20)->nullable();           // which PC (its code)
            $table->dateTime('logged_at')->index();
            $table->timestamps();

            $table->index(['subject_type', 'subject_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
