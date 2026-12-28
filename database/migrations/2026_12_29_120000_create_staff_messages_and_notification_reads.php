<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages between the shop's people (copied to its other PCs) and what each person has already read (this PC only). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->uuid('sender_uuid')->index();
            $t->string('sender_name', 255);
            $t->uuid('recipient_uuid')->nullable()->index();   // empty = everyone in the shop
            $t->text('body');
            $t->dateTime('sent_at')->index();
            $t->timestamps();
        });

        Schema::create('message_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('peer', 36);                            // the other person's uuid, or "all"
            $t->unsignedBigInteger('last_id')->default(0);
            $t->unique(['user_id', 'peer']);
        });

        Schema::create('notification_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('key', 80);
            $t->mediumText('tokens');                          // JSON: what the notification was about when it was read
            $t->timestamps();
            $t->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reads');
        Schema::dropIfExists('message_reads');
        Schema::dropIfExists('staff_messages');
    }
};
