<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What happened to every held bill, on every PC of the shop (the admin's "Held Bills" page).
 * The cart itself stays in held_bills on the PC that holds it: only that PC can open or sell it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('held_bill_records', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();                        // the same uuid as the held bill
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('user_name', 255)->nullable();
            $t->string('device', 20)->nullable();              // which PC (its code)
            $t->string('customer_name', 255)->nullable();
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->mediumText('items')->nullable();               // JSON: [{"name", "quantity", "price"}]
            $t->dateTime('first_held_at')->nullable();
            $t->dateTime('held_at')->index();                  // the last time it was put on hold
            $t->unsignedInteger('times_held')->default(1);
            $t->string('status', 20)->default('held')->index(); // held | completed | deleted | expired
            $t->dateTime('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('closed_by_name', 255)->nullable();
            $t->string('invoice_no', 40)->nullable();
            $t->timestamps();
        });

        // Bills that are on hold while the app is being updated
        $device = DB::table('settings')->where('key', 'device_code')->value('value');

        foreach (DB::table('held_bills')->get() as $b) {
            DB::table('held_bill_records')->insert([
                'uuid'          => $b->uuid,
                'user_id'       => $b->user_id,
                'user_name'     => DB::table('users')->where('id', $b->user_id)->value('name'),
                'device'        => $device,
                'customer_name' => $b->customer_name,
                'discount'      => $b->discount,
                'total'         => $b->total,
                'items'         => json_encode(array_map(fn ($i) => [
                    'name' => mb_substr((string) ($i['name'] ?? ''), 0, 100), 'quantity' => $i['quantity'] ?? 0, 'price' => $i['price'] ?? 0,
                ], json_decode($b->items, true) ?: []), JSON_UNESCAPED_UNICODE),
                'first_held_at' => $b->held_at,
                'held_at'       => $b->held_at,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
            DB::table('sync_queue')->insert([
                'table_name' => 'held_bill_records', 'uuid' => $b->uuid, 'action' => 'upsert', 'tries' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('sync_queue')->where('table_name', 'held_bill_records')->delete();
        Schema::dropIfExists('held_bill_records');
    }
};
