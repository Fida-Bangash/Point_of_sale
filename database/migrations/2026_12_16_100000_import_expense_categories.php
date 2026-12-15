<?php

use App\Models\ExpenseCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Expenses recorded before the category list existed were typed freely on the Accounts page. Their names
 * become categories once, here, instead of on every page load. Each name gets the same uuid on every PC.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('account_entries')->where('type', 'expense')->whereNotNull('category')
            ->distinct()->pluck('category')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->each(function (string $name) {
                if (! ExpenseCategory::findByName($name)) {
                    ExpenseCategory::createNamed($name);
                }
            });
    }

    public function down(): void
    {
        // The categories stay: they are shop records and may already be on the server.
    }
};
