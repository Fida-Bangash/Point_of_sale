<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timed prices, company schemes (and the claims received for them), basic accounting (heads and
 * entries), credit / debit notes and the cheque register.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A different rate at certain hours / days (happy hour, night rate, weekend rate)
        Schema::create('timed_prices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->string('scope', 20)->default('product');     // product | category | all
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 20)->default('fixed');        // fixed (this price) | percent (+/- on the price)
            $table->decimal('value', 12, 2);
            $table->string('days', 20)->nullable();              // ISO weekdays "1,2,3" (1 = Monday); empty = every day
            $table->string('start_time', 5)->nullable();         // "16:00"; empty = from midnight
            $table->string('end_time', 5)->nullable();           // "18:00"; may be before start (crosses midnight)
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A company's offer to the shop: so much per unit (or %) sold / bought, claimed back from the company
        Schema::create('company_schemes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->string('company', 100)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();   // who pays the claim
            $table->string('scope', 20)->default('product');     // product | category | brand
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('basis', 20)->default('sale');        // sale | purchase
            $table->string('claim_type', 20)->default('per_unit'); // per_unit | percent
            $table->decimal('claim_value', 12, 2);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('scheme_claims', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_scheme_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                        // account (money received) | supplier (less to pay)
            $table->foreignId('money_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->dateTime('received_at');
            $table->timestamps();
        });

        // Accounting heads: capital, loans, furniture, other income, ...
        Schema::create('ledger_heads', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->string('type', 20);                          // asset | liability | equity | income | expense
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // One voucher: money in from a head, money out to a head, or head to head
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('entry_no', 40)->unique();
            $table->string('kind', 20);                          // receive | pay | journal
            $table->foreignId('debit_head_id')->nullable()->constrained('ledger_heads')->nullOnDelete();
            $table->foreignId('credit_head_id')->nullable()->constrained('ledger_heads')->nullOnDelete();
            $table->foreignId('money_account_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('description', 500)->nullable();
            $table->uuid('reverses_uuid')->nullable();           // a correction of this entry
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('entry_date');
            $table->timestamps();
        });

        // Credit / debit notes to customers and suppliers
        Schema::create('account_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('note_no', 40)->unique();
            $table->string('kind', 10);                          // credit | debit
            $table->string('party', 20);                         // customer | supplier
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reason', 500);
            $table->string('reference', 60)->nullable();         // invoice / bill no it is about
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('note_date');
            $table->timestamps();
        });

        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('direction', 5);                      // in (received) | out (issued)
            $table->string('cheque_no', 40);
            $table->string('bank_name', 100)->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('cheque_date');                         // the date written on it (post-dated cheques)
            $table->string('party', 20);                         // customer | supplier | other
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('party_name', 255)->nullable();
            $table->foreignId('money_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending');    // pending | deposited | cleared | bounced | cancelled
            $table->dateTime('status_at')->nullable();
            $table->uuid('posted_uuid')->nullable();             // the ledger / account line made when it cleared
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'cheque_date']);
        });
    }

    public function down(): void
    {
        foreach (['cheques', 'account_notes', 'journal_entries', 'ledger_heads', 'scheme_claims', 'company_schemes', 'timed_prices'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
