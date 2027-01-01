<?php

namespace Database\Seeders;

use App\Models\AccountEntry;
use App\Models\Brand;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Cheque;
use App\Models\CompanyScheme;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\DiscountRule;
use App\Models\ExpenseCategory;
use App\Models\HeldBill;
use App\Models\HeldBillRecord;
use App\Models\LedgerHead;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\StaffMessage;
use App\Models\StockAdjustment;
use App\Models\Subcategory;
use App\Models\Supplier;
use App\Models\TimedPrice;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Services\ExchangeService;
use App\Services\ExpenseService;
use App\Services\LedgerService;
use App\Services\NoteChequeService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseService;
use App\Services\QuotationService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\SchemeService;
use App\Services\StockService;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Demo data for an empty shop: 200 records in every section, spread over last month and this month.
 *
 *     php artisan db:seed --class=DemoDataSeeder --force
 *
 * Everything is made by the app's own services, one event after the other with the clock set to its time, so stock,
 * cash, accounts and balances agree with each other. Nothing of it is uploaded: it never stays on the sync queue.
 */
class DemoDataSeeder extends Seeder
{
    private const COUNT = 200;

    private const SALES = 800;

    /** This part of the records is from last month, the rest from this month. */
    private const LAST_MONTH = 0.6;

    private User $user;

    private Carbon $end;

    /** @var array<string, int> how many of each kind could not be made */
    private array $skipped = [];

    public function run(): void
    {
        if (Product::query()->exists() || Sale::query()->exists() || Customer::query()->exists()) {
            throw new RuntimeException('This shop already has data. The demo data is only for an empty shop.');
        }

        $this->user = User::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->end = now()->subMinute();
        mt_srand(20270102);
        Auth::setUser($this->user);

        try {
            // All or nothing. The queue is emptied before the commit, so a running sync never sees these records
            DB::transaction(function () {
                $queued = (int) DB::table('sync_queue')->max('id');
                $this->catalogue();
                $this->days();
                DB::table('sync_queue')->where('id', '>', $queued)->delete();
            });
        } finally {
            Carbon::setTestNow();
        }

        foreach ($this->skipped as $kind => $count) {
            $this->command?->warn("{$kind}: {$count} not made");
        }
    }

    // ------------------------------------------------------------------ lists

    private function catalogue(): void
    {
        $start = $this->end->copy()->subMonthNoOverflow()->startOfMonth()->setTime(8, 0);
        Carbon::setTestNow($start);

        $goods = [
            'Tea' => ['Pack', 420], 'Rice' => ['Kilogram', 330], 'Cooking Oil' => ['Litre', 540], 'Sugar' => ['Kilogram', 150], 'Flour' => ['Kilogram', 130],
            'Milk' => ['Litre', 290], 'Biscuits' => ['Box', 360], 'Soap' => ['Piece', 140], 'Shampoo' => ['Piece', 480], 'Detergent' => ['Kilogram', 460],
            'Spices' => ['Pack', 180], 'Pulses' => ['Kilogram', 390], 'Juice' => ['Litre', 260], 'Cold Drink' => ['Piece', 190], 'Chocolate' => ['Piece', 120],
            'Noodles' => ['Pack', 80], 'Jam' => ['Piece', 410], 'Ketchup' => ['Piece', 350], 'Toothpaste' => ['Piece', 230], 'Tissue' => ['Box', 210],
        ];
        $kinds = ['Premium', 'Classic', 'Family', 'Economy', 'Gold', 'Fresh', 'Special', 'Daily', 'Royal', 'Super'];
        $units = Unit::query()->pluck('id', 'name');
        $brands = $this->words(['Tapal', 'Sufi', 'Dalda', 'National', 'Shan', 'Olpers', 'Nestle', 'Rafhan', 'Lux', 'Ariel', 'Habib', 'Guard', 'Falak', 'Bake', 'Peek', 'Noor', 'Anmol', 'Zaiqa', 'Mehran', 'Kolson'],
            ['Foods', 'Gold', 'Select', 'Home', 'Plus', 'Star', 'Pure', 'Choice', 'Fresh', 'Traders']);

        foreach ($brands as $name) {
            Brand::create(['name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);
        }

        $i = 0;
        foreach ($goods as $good => [$unit, $price]) {
            foreach ($kinds as $kind) {
                $i++;
                $category = Category::create(['name' => "{$kind} {$good}", 'slug' => Str::slug("{$kind} {$good}"), 'is_active' => true]);
                $sub = Subcategory::create(['category_id' => $category->id, 'name' => "{$good} {$unit}", 'is_active' => true]);
                $sell = (int) round($price * (0.7 + 0.07 * ($i % 10)) / 5) * 5;
                Product::create([
                    'name' => Str::before($brands[$i - 1], ' ')." {$kind} {$good}", 'sku' => sprintf('DEMO-%04d', $i), 'barcode' => '8964000'.sprintf('%06d', $i),
                    'category_id' => $category->id, 'subcategory_id' => $sub->id, 'brand_id' => $i, 'unit_id' => $units[$unit] ?? $units->first(),
                    'purchase_price' => round($sell * mt_rand(76, 86) / 100, 2), 'selling_price' => $sell, 'quantity' => 0,
                    'alert_quantity' => $i % 5 === 0 ? 70 : 10, 'is_active' => true,
                ]);
            }
        }

        // The records below point at each other by number (product 1 to 200...)
        if ((int) Product::query()->max('id') !== self::COUNT || (int) Brand::query()->max('id') !== self::COUNT) {
            throw new RuntimeException('The demo data needs tables that were never used (their numbers must start at 1).');
        }

        $people = $this->words(['Ahmed', 'Bilal', 'Imran', 'Usman', 'Kamran', 'Farhan', 'Zahid', 'Nasir', 'Tariq', 'Waqas', 'Hamza', 'Saad', 'Adnan', 'Junaid', 'Rashid', 'Ayesha', 'Fatima', 'Zainab', 'Maryam', 'Hina'],
            ['Khan', 'Ali', 'Hussain', 'Shah', 'Malik', 'Qureshi', 'Butt', 'Afridi', 'Raza', 'Iqbal']);
        $cities = ['Peshawar', 'Lahore', 'Karachi', 'Islamabad', 'Mardan', 'Multan', 'Swat', 'Quetta'];

        foreach ($people as $n => $name) {
            Customer::create([
                'name' => $name, 'phone' => '0300'.sprintf('%07d', 1000000 + $n * 137), 'city' => $cities[$n % 8], 'address' => 'Street '.($n % 30 + 1).', '.$cities[$n % 8],
                'credit_limit' => $n % 4 === 0 ? null : 60000, 'discount_percent' => $n % 20 === 0 ? 2 : 0, 'is_active' => true,
            ]);
            Supplier::create([
                'name' => Str::before($brands[$n], ' ').' '.Str::afterLast($name, ' ').' Distributors', 'company' => $brands[$n], 'phone' => '0311'.sprintf('%07d', 2000000 + $n * 151),
                'city' => $cities[($n + 3) % 8], 'address' => 'Market Road, '.$cities[($n + 3) % 8], 'is_active' => true,
            ]);
        }

        foreach (['Rent', 'Electricity', 'Gas', 'Internet', 'Tea & Food', 'Transport', 'Repair', 'Cleaning', 'Packing', 'Staff Salary', 'Printing', 'Charity'] as $name) {
            ExpenseCategory::findByName($name) ?? ExpenseCategory::createNamed($name);
        }

        foreach (['Furniture' => 'asset', 'Computers' => 'asset', 'Shop Advance' => 'asset', 'Bank Loan' => 'liability', 'Family Loan' => 'liability', 'Owner Capital' => 'equity',
            'Owner Drawings' => 'equity', 'Shelf Rent Income' => 'income', 'Commission Income' => 'income', 'Bank Charges' => 'expense', 'Legal Fee' => 'expense', 'Advertising' => 'expense'] as $name => $type) {
            LedgerHead::create(['name' => $name, 'type' => $type, 'opening_balance' => 0, 'is_active' => true]);
        }

        app(AccountService::class)->ensureDefaults();
        foreach (['till' => 20000, 'bank' => 6000000, 'easypaisa' => 400000, 'jazzcash' => 400000] as $code => $amount) {
            MoneyAccount::query()->where('code', $code)->first()?->update(['opening_balance' => $amount, 'opening_date' => $start]);
        }

        // Short offers, each for one product; only a few are running today
        foreach ($this->times(self::COUNT) as $n => $from) {
            $until = $from->copy()->addDays(2);
            $window = ['starts_on' => $from->toDateString(), 'ends_on' => $until->toDateString(), 'is_active' => $n % 4 !== 0];
            $product = Product::query()->find($n + 1);
            DiscountRule::create(['name' => "{$product->name} offer", 'type' => 'percent', 'value' => mt_rand(2, 6), 'scope' => 'product', 'product_id' => $product->id, 'min_quantity' => 2] + $window);
            TimedPrice::create(['name' => "{$product->name} evening price", 'scope' => 'product', 'product_id' => $product->id, 'mode' => 'percent', 'value' => -mt_rand(1, 4), 'start_time' => '18:00', 'end_time' => '20:00'] + $window);
            CompanyScheme::create(['name' => $brands[$n].' scheme', 'company' => $brands[$n], 'supplier_id' => $n + 1, 'scope' => 'product', 'product_id' => $product->id, 'basis' => 'sale', 'claim_type' => 'percent',
                'claim_value' => mt_rand(1, 4), 'starts_on' => $start->toDateString(), 'ends_on' => $this->end->copy()->endOfMonth()->toDateString(), 'is_active' => true]);
        }
    }

    // ------------------------------------------------------------------ the two months

    private function days(): void
    {
        $events = [];
        $add = function (string $kind, int $count) use (&$events) {
            foreach ($this->times($count) as $n => $time) {
                $events[] = [$time, $kind, $n];
            }
        };

        foreach (['purchase' => self::COUNT - 40, 'sale' => self::SALES] + array_fill_keys(['return', 'exchange', 'customerPayment', 'supplierPayment', 'purchaseReturn', 'expense', 'transfer', 'correction',
            'cash', 'stock', 'quotation', 'request', 'order', 'note', 'cheque', 'journal', 'claim', 'price', 'held', 'message'], self::COUNT) as $kind => $count) {
            $add($kind, $count);
        }

        // The first morning: goods for the empty shelves
        for ($n = 0; $n < 40; $n++) {
            $events[] = [$this->open($this->end->copy()->subMonthNoOverflow()->startOfMonth())->addMinute(), 'firstPurchase', $n];
        }

        usort($events, fn ($a, $b) => $a[0] <=> $b[0]);
        $sessions = app(CashSessionService::class);
        $day = null;
        $cash = 20000.0;
        $waiting = [];

        foreach ($events as [$time, $kind, $n]) {
            if ($day !== $time->toDateString()) {
                $cash = $day ? $this->closeDay($day, $cash) : $cash;
                $day = $time->toDateString();
                Carbon::setTestNow($this->open($time));
                $sessions->open($cash, $this->user->id);
            }

            Carbon::setTestNow($time);

            // What could not be done yet (nothing sold yet that could come back...) gets another chance
            $retry = array_splice($waiting, 0, 3);
            foreach ([[$kind, $n], ...$retry] as [$what, $number]) {
                if (! $this->attempt(fn () => $this->{$what}($number))) {
                    $waiting[] = [$what, $number];
                }
            }
        }

        for ($round = 0; $round < 15 && $waiting; $round++) {
            $waiting = array_values(array_filter($waiting, fn ($w) => ! $this->attempt(fn () => $this->{$w[0]}($w[1]))));
        }

        $this->skipped = array_count_values(array_column($waiting, 0));

        if ($day !== $this->end->toDateString()) {
            $this->closeDay($day, $cash);
        }
    }

    private function attempt(Closure $make): bool
    {
        try {
            return DB::transaction($make) !== false;
        } catch (ValidationException) {
            return false;   // the app's own rules said no: not enough stock, money, or a credit limit
        }
    }

    private function closeDay(string $day, float $cash): float
    {
        Carbon::setTestNow(Carbon::parse($day.' 22:30:00'));
        $session = CashSession::current();
        $expected = (float) app(CashSummaryService::class)->forSession($session, now())['expected'];
        $difference = mt_rand(1, 6) === 1 && $expected > 500 ? mt_rand(-20, 20) * 10 : 0;
        app(CashSessionService::class)->close($session, $expected + $difference, $difference ? 'Counted twice, small difference.' : null, $this->user->id);

        return $expected + $difference;
    }

    private function open(Carbon $time): Carbon
    {
        $nine = $time->copy()->setTime(9, 0);

        // Early in the morning today's day is opened early, so that today has records too
        return $time->toDateString() === $this->end->toDateString() && $this->end->lt($nine->copy()->addHour())
            ? $time->copy()->startOfDay()->addSeconds(30) : $nine;
    }

    /** @return list<Carbon> in order, inside the opening hours of last month and this month */
    private function times(int $count): array
    {
        $last = $this->end->copy()->subMonthNoOverflow()->startOfMonth();
        $times = [];

        for ($i = 0; $i < $count; $i++) {
            $month = $i < $count * self::LAST_MONTH ? $last : $this->end->copy()->startOfMonth();
            $days = $month->is($last) ? $last->daysInMonth : $this->end->day;
            $day = $month->copy()->addDays(mt_rand(0, $days - 1));
            $from = $this->open($day)->addMinutes($day->isSameDay($this->end) ? 1 : 30);
            $to = min($day->copy()->setTime(22, 0), $this->end);
            $times[] = $from->copy()->addSeconds(mt_rand(0, (int) max(0, $from->diffInSeconds($to, false))));
        }

        sort($times);

        return $times;
    }

    // ------------------------------------------------------------------ one record of each kind (false = not possible now)

    protected function firstPurchase(int $n): mixed
    {
        return $this->buy($n + 1, range($n * 5 + 1, $n * 5 + 5), 35, 60);
    }

    protected function purchase(int $n): mixed
    {
        // Every third one brings the goods of an order
        $order = $n % 3 === 0 ? PurchaseOrder::query()->where('status', PurchaseOrder::OPEN)->where('ordered_at', '<', now()->subHours(6))->orderBy('id')->first() : null;

        if ($order) {
            $purchase = app(PurchaseService::class)->create([
                'supplier_id' => $order->supplier_id, 'bill_no' => 'B-'.mt_rand(1000, 9999),
                'items' => $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_cost' => (float) $i->unit_cost])->all(),
            ], $this->user->id);

            return app(PurchaseOrderService::class)->receive($order, $purchase);
        }

        return $this->buy($n % self::COUNT + 1, $this->ids(mt_rand(2, 4)), 8, 20);
    }

    private function buy(int $supplier, array $products, int $min, int $max): Purchase
    {
        $items = Product::query()->findMany($products)->map(fn (Product $p) => [
            'product_id' => $p->id, 'quantity' => mt_rand($min, $max), 'unit_cost' => round((float) $p->selling_price * mt_rand(76, 86) / 100, 2),
            'expiry_date' => now()->addDays(mt_rand(20, 300))->toDateString(),
        ])->all();
        $total = array_sum(array_map(fn ($i) => round($i['quantity'] * $i['unit_cost'], 2), $items));

        return app(PurchaseService::class)->create([
            'supplier_id' => $supplier, 'bill_no' => 'B-'.mt_rand(1000, 9999), 'items' => $items,
            'paid' => mt_rand(0, 2) === 0 ? round($total / 2) : 0, 'money_account_id' => $this->account('bank')->id,
        ], $this->user->id);
    }

    protected function sale(int $n): mixed
    {
        $credit = mt_rand(1, 4) === 1;
        $customer = $credit || mt_rand(1, 3) === 1 ? mt_rand(1, self::COUNT) : null;

        return app(SaleService::class)->create([
            'items' => $this->basket(mt_rand(1, 4)), 'customer_id' => $customer, 'paid' => 0, 'paid_exact' => ! $credit,
            'payment_method' => $credit ? Sale::CREDIT_METHOD : $this->pick(['cash', 'cash', 'cash', 'card', 'easypaisa', 'jazzcash']),
        ], $this->user->id);
    }

    protected function return(int $n): mixed
    {
        $sale = $this->soldBefore();

        return $sale ? app(ReturnService::class)->create($sale, [
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => true]],
            'refund_method' => $sale->customer_id ? ReturnService::REFUND_LEDGER : 'cash',
            'reason' => $this->pick(['Wrong item', 'Damaged pack', 'Customer changed mind', 'Extra quantity']),
        ], $this->user->id) : false;
    }

    protected function exchange(int $n): mixed
    {
        $sale = $this->soldBefore();

        return $sale ? app(ExchangeService::class)->create($sale, [
            'return_items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => true]],
            'new_items' => $this->basket(1), 'payment_method' => 'cash', 'reason' => 'Other size wanted',
        ], $this->user->id) : false;
    }

    private function soldBefore(): ?Sale
    {
        return Sale::query()->with('items')->where('status', 'completed')->where('exchange_credit', 0)->where('sold_at', '<', now())->inRandomOrder(mt_rand())->first();
    }

    protected function customerPayment(int $n): mixed
    {
        $row = CustomerLedger::query()->selectRaw('customer_id, SUM(amount) AS balance')->groupBy('customer_id')->havingRaw('SUM(amount) >= 50')->inRandomOrder(mt_rand())->first();

        return $row ? app(LedgerService::class)->receivePayment(Customer::query()->find($row->customer_id), max(50, round($row->balance * mt_rand(2, 5) / 10)), null,
            $this->user->id, now(), $this->pick(['cash', 'cash', 'bank', 'easypaisa'])) : false;
    }

    protected function supplierPayment(int $n): mixed
    {
        $row = DB::table('supplier_ledger')->selectRaw('supplier_id, SUM(amount) AS balance')->groupBy('supplier_id')->havingRaw('SUM(amount) >= 1000')->inRandomOrder(mt_rand())->first();

        return $row ? app(PurchaseService::class)->pay(Supplier::query()->find($row->supplier_id), round($row->balance * mt_rand(2, 5) / 10), $this->account('bank')->id, null, $this->user->id) : false;
    }

    protected function purchaseReturn(int $n): mixed
    {
        $purchase = Purchase::query()->valid()->with('items')->inRandomOrder(mt_rand())->first();
        $item = $purchase?->items->random();

        return $item ? app(PurchaseService::class)->returnGoods($purchase, [$item->id => mt_rand(1, 2)], 0, null, null, $this->user->id, $this->pick(array_keys(PurchaseReturn::REASONS))) : false;
    }

    protected function expense(int $n): mixed
    {
        $small = $n % 3 === 0;

        $entry = app(AccountService::class)->expense($this->account($small ? 'till' : 'bank'), $small ? mt_rand(5, 30) * 10 : mt_rand(4, 24) * 50,
            ExpenseCategory::query()->orderBy('id')->skip($n % 12)->first()->name, 'Paid by hand', $this->user->id);

        return $n % 25 === 24 ? app(ExpenseService::class)->void($entry, $this->user->id) : $entry;
    }

    protected function transfer(int $n): mixed
    {
        app(AccountService::class)->transfer($this->account($this->pick(['easypaisa', 'jazzcash'])), $this->account('bank'), mt_rand(5, 30) * 100, 'Deposit', $this->user->id);

        return true;
    }

    protected function correction(int $n): AccountEntry
    {
        return app(AccountService::class)->adjust($this->account($this->pick(['bank', 'easypaisa', 'jazzcash'])), ($n % 2 ? -1 : 1) * mt_rand(1, 20) * 10, 'Balance checked with the statement', $this->user->id);
    }

    protected function cash(int $n): CashMovement
    {
        return app(CashSessionService::class)->addMovement(CashSession::current(), $n % 2 ? CashMovement::OUT : CashMovement::IN, mt_rand(2, 20) * 50,
            $n % 2 ? $this->pick(['Owner drawing', 'Small change given', 'Delivery fare']) : $this->pick(['Change from the bank', 'Owner put cash in']), $this->user->id);
    }

    protected function stock(int $n): StockAdjustment
    {
        $reason = $this->pick(['damaged', 'expired', 'lost', 'own_use', 'found', 'count']);

        return app(StockService::class)->adjust(mt_rand(1, self::COUNT), $reason === 'found' || ($reason === 'count' && $n % 2) ? StockService::MODE_IN : StockService::MODE_OUT, mt_rand(1, 2), $reason, null, $this->user->id);
    }

    protected function quotation(int $n): mixed
    {
        $quotation = app(QuotationService::class)->save([
            'items' => array_map(fn ($i) => $i + ['unit_price' => (float) Product::query()->find($i['product_id'])->selling_price], $this->basket(mt_rand(2, 4))),
            'valid_until' => now()->addDays(10)->toDateString(), 'customer_id' => mt_rand(1, self::COUNT),
        ], $this->user->id);

        if ($n % 5 === 0) {
            return app(QuotationService::class)->convert($quotation, ['payment_method' => 'cash', 'paid' => $quotation->total], $this->user->id);
        }

        return $quotation->update(['status' => [1 => Quotation::STATUS_SENT, 2 => Quotation::STATUS_ACCEPTED, 3 => Quotation::STATUS_REJECTED, 4 => Quotation::STATUS_DRAFT][$n % 5]]);
    }

    protected function request(int $n): mixed
    {
        $orders = app(PurchaseOrderService::class);
        $request = $orders->request(['product_id' => $n % self::COUNT + 1, 'quantity' => mt_rand(5, 20), 'note' => $n % 4 === 0 ? 'Customers ask for it' : null], $this->user->id);

        if ($n % 6 === 0) {
            $orders->reject($request, 'Enough in stock', $this->user->id);
        }

        return $request;
    }

    protected function order(int $n): PurchaseOrder
    {
        $request = PurchaseRequest::query()->where('status', PurchaseRequest::PENDING)->orderBy('id')->first();
        $ids = array_values(array_unique([...($request ? [$request->product_id] : []), ...$this->ids(2)]));
        $orders = app(PurchaseOrderService::class);
        $order = $orders->create([
            'supplier_id' => $n + 1, 'expected_on' => now()->addDays(4)->toDateString(), 'request_ids' => $request && $n % 2 ? [$request->id] : [],
            'items' => array_map(fn ($id) => ['product_id' => $id, 'quantity' => mt_rand(6, 15), 'unit_cost' => round((float) Product::query()->find($id)->selling_price * 0.8, 2)], $ids),
        ], $this->user->id);

        if ($n % 10 === 9) {
            $orders->cancel($order, $this->user->id);
        }

        return $order;
    }

    protected function note(int $n): mixed
    {
        $party = $n % 4 < 2 ? 'customer' : 'supplier';

        return app(NoteChequeService::class)->issueNote([
            'kind' => $n % 2 ? 'debit' : 'credit', 'party' => $party, $party.'_id' => mt_rand(1, self::COUNT), 'amount' => mt_rand(2, 20) * 25,
            'reason' => $this->pick(['Rate difference', 'Short supply', 'Goodwill', 'Missed on the bill']),
        ], $this->user->id);
    }

    protected function cheque(int $n): mixed
    {
        $service = app(NoteChequeService::class);
        $party = ['customer', 'supplier', 'other'][$n % 3];
        $cheque = $service->addCheque([
            'direction' => $party === 'supplier' ? 'out' : 'in', 'cheque_no' => (string) (500100 + $n), 'bank_name' => $this->pick(['HBL', 'UBL', 'MCB', 'Meezan Bank', 'Allied Bank']),
            'amount' => mt_rand(4, 40) * 250, 'cheque_date' => now()->addDays($n % 5 === 0 ? 7 : 0)->toDateString(), 'party' => $party,
            $party.'_id' => mt_rand(1, self::COUNT), 'party_name' => 'Karim Traders', 'money_account_id' => $this->account('bank')->id,
        ], $this->user->id);
        $status = [1 => Cheque::CLEARED, 2 => $party === 'supplier' ? null : Cheque::DEPOSITED, 3 => Cheque::BOUNCED, 4 => Cheque::CLEARED][$n % 5] ?? null;

        return $status ? $service->setStatus($cheque, $status, null, $this->user->id) : $cheque;
    }

    protected function journal(int $n): mixed
    {
        $head = fn (string $name) => LedgerHead::query()->where('name', $name)->value('id');
        $bank = $this->account('bank')->id;

        return app(AccountingService::class)->record(['amount' => mt_rand(4, 60) * 50] + match ($n % 4) {
            0 => ['kind' => 'receive', 'credit_head_id' => $head($this->pick(['Shelf Rent Income', 'Commission Income'])), 'money_account_id' => $bank, 'description' => 'Received in the bank'],
            1 => ['kind' => 'pay', 'debit_head_id' => $head($this->pick(['Bank Charges', 'Advertising', 'Legal Fee'])), 'money_account_id' => $bank, 'description' => 'Paid from the bank'],
            2 => ['kind' => 'pay', 'debit_head_id' => $head('Owner Drawings'), 'money_account_id' => $bank, 'description' => 'Taken by the owner'],
            default => ['kind' => 'journal', 'debit_head_id' => $head('Furniture'), 'credit_head_id' => $head('Family Loan'), 'description' => 'Bought on loan'],
        }, $this->user->id);
    }

    protected function claim(int $n): mixed
    {
        return app(SchemeService::class)->receive(CompanyScheme::query()->find($n + 1), [
            'amount' => mt_rand(2, 30) * 10, 'method' => $n % 2 ? 'account' : 'supplier', 'money_account_id' => $this->account('bank')->id,
        ], $this->user->id);
    }

    protected function price(int $n): bool
    {
        $product = Product::query()->find($n + 1);
        $product->priceSource = 'rates';

        return $product->update(['selling_price' => (float) $product->selling_price + $this->pick([5, 10, 15])]);
    }

    protected function held(int $n): mixed
    {
        $items = array_map(function ($i) {
            $p = Product::query()->find($i['product_id']);

            return ['product_id' => $p->id, 'product_uuid' => $p->uuid, 'barcode' => $p->barcode, 'sku' => $p->sku, 'name' => $p->name, 'price' => (float) $p->selling_price, 'quantity' => $i['quantity']];
        }, $this->basket(mt_rand(1, 3)));
        $customer = Customer::query()->find(mt_rand(1, self::COUNT));
        $bill = HeldBill::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $this->user->id, 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'discount' => 0,
            'total' => round(array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)), 2), 'items' => $items,
            'held_at' => now(), 'expires_at' => now()->addDays((int) config('pos.held_bills.ttl_days')),
        ]);
        HeldBillRecord::held($bill);

        // The last few are still waiting on the POS screen
        if ($n < self::COUNT - 5) {
            $status = [HeldBillRecord::COMPLETED, HeldBillRecord::DELETED, HeldBillRecord::EXPIRED][$n % 3];
            $bill->finish($status, $this->user, $status === HeldBillRecord::COMPLETED ? Sale::query()->latest('id')->value('invoice_no') : null);
        }

        return $bill;
    }

    protected function message(int $n): StaffMessage
    {
        return StaffMessage::create([
            'sender_uuid' => $this->user->uuid, 'sender_name' => $this->user->name, 'sent_at' => now(),
            'body' => $this->pick(['Please check the low stock list.', 'New goods have arrived.', 'Close the day on time tonight.', 'The rate list is updated.', 'Call the supplier about the order.']),
        ]);
    }

    // ------------------------------------------------------------------ helpers

    private function account(string $code): MoneyAccount
    {
        return MoneyAccount::query()->where('code', $code)->firstOrFail();
    }

    /** @return list<array{product_id: int, quantity: int}> */
    private function basket(int $lines): array
    {
        return array_map(fn ($id) => ['product_id' => $id, 'quantity' => mt_rand(1, 3)], $this->ids($lines));
    }

    /** @return list<int> different product ids */
    private function ids(int $count): array
    {
        $ids = [];
        while (count($ids) < $count) {
            $id = mt_rand(1, self::COUNT);
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    private function pick(array $from): mixed
    {
        return $from[mt_rand(0, count($from) - 1)];
    }

    /** @return list<string> 20 x 10 = 200 names, each of them once */
    private function words(array $first, array $second): array
    {
        $words = [];
        for ($i = 0; $i < self::COUNT; $i++) {
            $words[] = $first[$i % 20].' '.$second[intdiv($i, 20)];
        }

        return $words;
    }
}
