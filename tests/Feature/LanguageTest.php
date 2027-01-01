<?php

namespace Tests\Feature;

use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\ShopViewController;
use App\Http\Controllers\UnitController;
use App\Models;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\OperationsReportService;
use App\Services\ReportService;
use App\Support\ActivityLogger;
use App\Support\DarkTheme;
use App\Support\Language;
use App\Support\PrinterSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    /** Label lists that are written in English in the code and translated where they are shown. */
    private const LABELS = [
        [Models\AccountEntry::class, 'TYPE_LABELS'], [Models\ActivityLog::class, 'ACTIONS'], [Models\Cheque::class, 'STATUSES'],
        [Models\CompanyScheme::class, 'SCOPES'], [Models\CompanyScheme::class, 'BASES'], [Models\CompanyScheme::class, 'CLAIMS'],
        [Models\CustomerLedger::class, 'TYPES'], [Models\CustomerLedger::class, 'PAYMENT_METHODS'], [Models\DiscountRule::class, 'SCOPES'],
        [Models\HeldBillRecord::class, 'STATUSES'], [Models\JournalEntry::class, 'KINDS'], [Models\LedgerHead::class, 'TYPES'],
        [Models\LedgerHead::class, 'SHORT'], [Models\MoneyAccount::class, 'TYPES'], [Models\MoneyAccount::class, 'METHODS'],
        [Models\PriceChange::class, 'SOURCES'], [Models\PurchaseOrder::class, 'STATUSES'], [Models\PurchaseRequest::class, 'STATUSES'],
        [Models\PurchaseReturn::class, 'REASONS'], [Models\Quotation::class, 'STATUSES'], [Sale::class, 'PAYMENT_METHODS'],
        [Models\SchemeClaim::class, 'METHODS'], [ShopSetting::class, 'RECEIPT_SWITCHES'], [ShopSetting::class, 'TAX_MODES'],
        [Models\StockMovement::class, 'TYPE_LABELS'], [Models\SupplierLedger::class, 'TYPES'], [Models\TimedPrice::class, 'SCOPES'],
        [Models\TimedPrice::class, 'MODES'], [Models\TimedPrice::class, 'DAYS'], [User::class, 'ROLE_LABELS'],
        [OperationsReportService::class, 'INVOICE_STATUSES'], [ReportService::class, 'PERIODS'], [DarkTheme::class, 'ACCENTS'],
        [PrinterSettings::class, 'PAPERS'], [PrinterSettings::class, 'AUTO'], [LabelController::class, 'SIZES'],
        [BrandController::class, 'MESSAGES'], [CategoryController::class, 'MESSAGES'], [UnitController::class, 'MESSAGES'],
    ];

    /** Words that are put together while the page is made: import columns, who a cheque is from, notes. */
    private const OTHER = [
        'Customer', 'Supplier', 'Other', 'Tax', 'Credit', 'Opening balance', 'Voided expense', 'Scheme claim', 'Exchange',
        'Purchase price', 'Selling price', 'Quantity', 'Alert quantity', 'SKU', 'Sku', 'Barcode', 'Category', 'Sub category', 'Brand', 'Unit',
        'name', 'sku', 'barcode', 'category', 'sub category', 'brand', 'unit', 'purchase price', 'selling price', 'alert quantity',
        'description', 'is active', 'Yes', 'Delete', 'Remove', 'Reverse', 'Reset', 'Clear', 'Close',
        // Laravel's own error pages
        'Unauthorized', 'Payment Required', 'Forbidden', 'Not Found', 'Page Expired', 'Too Many Requests', 'Server Error', 'Service Unavailable',
        'This action is unauthorized.',
    ];

    /** @return list<string> every English text the app can ask a translation for */
    public static function keys(): array
    {
        $keys = array_fill_keys(self::OTHER, true);

        $files = array_filter(
            [...File::allFiles(app_path()), ...File::allFiles(resource_path('views')), ...File::files(public_path('assets/js'))],
            fn ($f) => ! str_contains($f->getFilename(), '.min.'),
        );
        foreach ($files as $file) {
            preg_match_all('/(?<![\w>$])(?:__|t)\(\s*(?:[^\'"(),]{1,40}\? )?(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")(?:\s*:\s*(\'(?:[^\'\\\\]|\\\\.)*\'))?/s', $file->getContents(), $m);
            foreach (array_filter([...$m[1], ...$m[2]]) as $text) {
                $keys[str_replace(['\\\'', '\\"', '\\\\', '\\n'], ["'", '"', '\\', "\n"], substr($text, 1, -1))] = true;
            }
        }

        foreach (self::LABELS as [$class, $name]) {
            foreach ((new ReflectionClass($class))->getConstant($name) as $label) {
                $keys[$label] = true;
            }
        }
        foreach (Models\StockAdjustment::REASONS as [$label]) {
            $keys[$label] = true;
        }
        foreach (ShopViewController::SECTIONS as [$name]) {
            $keys[$name] = true;
        }
        foreach (Models\ActivityLog::SECTIONS as $section) {
            $keys[$section[0]] = true;
            foreach ($section[2] as $type) {
                $keys[ucfirst($type)] = true;
            }
        }
        foreach (ActivityLogger::WATCH as [$type]) {
            $keys[ucfirst($type)] = true;
        }
        foreach ((new ReflectionClass(Language::class))->getConstant('NOTES') as $note) {
            $keys[$note] = true;
        }
        foreach (config('permissions.groups') as $group => $labels) {
            $keys += array_fill_keys([$group, ...array_values($labels)], true);
        }
        $keys += array_fill_keys([...config('permissions.roles'), ...config('permissions.role_help')], true);

        return array_map('strval', array_keys($keys));
    }

    /** @return array<string, string> */
    private static function translations(string $code): array
    {
        return json_decode(File::get(lang_path("$code.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> the languages besides English */
    private static function others(): array
    {
        return array_values(array_diff(array_keys(Language::ALL), [Language::DEFAULT]));
    }

    public function test_every_text_of_the_app_is_translated_in_every_language(): void
    {
        $keys = array_values(array_filter(self::keys(), fn ($key) => preg_match('/[A-Za-z]{2}/', $key)));
        $this->assertGreaterThan(2000, count($keys));

        foreach (self::others() as $code) {
            $texts = self::translations($code);

            $this->assertSame([], array_values(array_diff($keys, array_keys($texts))), "Not translated in lang/$code.json");
            $this->assertSame([], array_keys(array_filter($texts, fn ($text) => ! is_string($text) || trim($text) === '')), "Empty in lang/$code.json");
        }
    }

    public function test_a_translation_keeps_the_values_and_the_markup_of_the_english_text(): void
    {
        $parts = function (string $text, array $names): array {
            $text = str_replace(':value2x', ':value2 x', $text);
            preg_match_all('/%s|<\/?\w+>/', $text, $m);
            foreach ($names as $name) {
                array_push($m[0], ...array_fill(0, preg_match_all('/:'.$name.'(?![a-z_0-9])/', $text), ":$name"));
            }
            sort($m[0]);

            return $m[0];
        };

        foreach (self::others() as $code) {
            foreach (self::translations($code) as $key => $text) {
                preg_match_all('/:([a-z_]+\d?)/', str_replace(':value2x', ':value2 x', $key), $m);
                $this->assertSame($parts($key, array_unique($m[1])), $parts($text, array_unique($m[1])), "$code: $key");
            }
        }
    }

    /** popups.js reads what a question will do from its words, to name and colour the button. */
    public function test_questions_are_recognised_by_the_popups_in_every_language(): void
    {
        preg_match_all("/^\t\t'?(it|de|ur-Latn)'?: \[(.+)\],?$/m", File::get(public_path('assets/js/popups.js')), $lines, PREG_SET_ORDER);
        $this->assertCount(3, $lines);

        foreach ($lines as [, $language, $rules]) {
            preg_match_all("#\[/(.+?)/, '(\w+)'\]#", $rules, $rules, PREG_SET_ORDER);

            foreach (self::translations(str_replace('-', '_', $language)) as $key => $text) {
                if (! preg_match('/^(Delete|Remove|Cancel|Reverse|Reset|Clear|Close)\b.*\?/', $key, $m)) {
                    continue;
                }
                $found = array_values(array_filter($rules, fn ($rule) => preg_match("/$rule[1]/u", $text)));
                $this->assertSame([$m[1]], array_column($found, 2), "$language: $text");
            }
        }
    }

    public function test_no_text_is_mistaken_for_a_file_of_laravel(): void
    {
        foreach (self::others() as $code) {
            app()->setLocale($code);
            foreach (self::keys() as $key) {
                $this->assertIsString(__($key), $key);
            }

            $laravel = array_keys(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
            $this->assertSame([], array_values(array_diff($laravel, ['custom'], array_keys(require lang_path("$code/validation.php")))));
        }
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }

    public function test_each_user_picks_a_language_and_keeps_it(): void
    {
        $user = $this->admin();

        $this->get('/signin')->assertSee('lang="en"', false);
        $this->post(route('language.update'), ['language' => 'de'])->assertRedirect()->assertCookie(Language::COOKIE, 'de');
        $this->withCookie(Language::COOKIE, 'de')->get('/signin')->assertOk()->assertSee('lang="de"', false)->assertSee('Anmelden');

        $this->actingAs($user)->post(route('language.update'), ['language' => 'it'])->assertCookie(Language::cookieOf($user), 'it');
        $this->withCookies([Language::COOKIE => 'de', Language::cookieOf($user) => 'it'])->get(route('product-list'))
            ->assertOk()->assertSee('Prodotti')->assertSee('/language/it.js', false);

        $this->post(route('language.update'), ['language' => 'xx'])->assertSessionHasErrors('language');
        $this->withCookies([Language::COOKIE => 'xx', Language::cookieOf($user) => '../en'])->get(route('product-list'))->assertSee('lang="en"', false);
    }

    public function test_scripts_get_the_translations(): void
    {
        $this->assertStringStartsWith('window.I18N = {', $this->get(route('language.script', 'ur_Latn'))->assertOk()->getContent());
        $this->get(route('language.script', 'xx'))->assertNotFound();
    }

    public function test_an_error_message_names_the_field_in_the_language_of_the_user(): void
    {
        $user = $this->admin();

        foreach (['it' => 'nome', 'de' => 'Name', 'ur_Latn' => 'naam'] as $code => $name) {
            app()->setLocale($code);
            $this->assertStringContainsString($name, validator([], ['name' => 'required'])->errors()->first());
        }
        $this->withCookie(Language::cookieOf($user), 'it')->actingAs($user)->post(route('brands.store'), [])
            ->assertSessionHasErrors(['name' => 'Il campo nome è obbligatorio.']);
    }

    public function test_notes_of_the_app_are_translated_and_typed_ones_are_not(): void
    {
        Language::use('ur_Latn');
        $this->assertSame('Purchase PUR-1 cancel hui (kharab maal)', Language::note('Purchase PUR-1 cancelled (kharab maal)'));
        $this->assertSame('Purchase PUR-1 cancel hui (Ghalat cheez)', Language::note('Purchase PUR-1 cancelled (wrong item)'));
        $this->assertSame('Bilal ne diye', Language::note('Bilal ne diye'));

        Language::use('en');
        $this->assertSame('Purchase PUR-1 cancelled', Language::note('Purchase PUR-1 cancelled'));
    }

    public function test_dates_and_times_are_in_the_language(): void
    {
        $when = now()->setDate(2026, 5, 4);

        foreach (['it' => ['maggio', '3 giorni fa'], 'de' => ['Mai', 'vor 3 Tagen'], 'ur_Latn' => ['May', '3 din pehle'], 'en' => ['May', '3 days ago']] as $code => [$month, $ago]) {
            Language::use($code);
            $this->assertSame($month, $when->copy()->translatedFormat('F'));
            $this->assertSame($ago, now()->subDays(3)->diffForHumans());
        }
    }

    public function test_printed_bills_can_have_their_own_language(): void
    {
        $user = $this->admin();
        $shop = ShopSetting::current();
        $shop->update(['receipt_design' => ['language' => 'it'] + $shop->receiptDesign()]);

        $this->withCookie(Language::cookieOf($user), 'de')->actingAs($user)->get(route('receipt-design.preview'))
            ->assertOk()->assertSee('lang="it"', false)->assertSee('Scontrino');
    }
}
