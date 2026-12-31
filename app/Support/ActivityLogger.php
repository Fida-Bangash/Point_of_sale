<?php

namespace App\Support;

use App\Models\AccountEntry;
use App\Models\AccountNote;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\CashAdjustment;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Cheque;
use App\Models\CompanyScheme;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\DiscountRule;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\LedgerHead;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\PurchaseReturn;
use App\Models\PurchaseVoid;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SchemeClaim;
use App\Models\ShopSetting;
use App\Models\StockAdjustment;
use App\Models\Subcategory;
use App\Models\Supplier;
use App\Models\TimedPrice;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * "Who changed what". Listens to the models below and writes an ActivityLog row for every change
 * made on this PC. Rows that arrive from another PC are saved quietly by sync, so they are never logged
 * twice: each PC logs its own changes and sync copies the log everywhere.
 */
class ActivityLogger
{
    /**
     * class => [type, events, label]
     * events: which of created / updated / deleted are logged ("money" records are only ever created).
     */
    public const WATCH = [
        Product::class => ['product', ['created', 'updated', 'deleted'], 'name'],
        Category::class => ['category', ['created', 'updated', 'deleted'], 'name'],
        Subcategory::class => ['sub category', ['created', 'updated', 'deleted'], 'name'],
        Brand::class => ['brand', ['created', 'updated', 'deleted'], 'name'],
        Unit::class => ['unit', ['created', 'updated', 'deleted'], 'name'],
        Customer::class => ['customer', ['created', 'updated', 'deleted'], 'name'],
        Supplier::class => ['supplier', ['created', 'updated', 'deleted'], 'name'],
        DiscountRule::class => ['discount offer', ['created', 'updated', 'deleted'], 'name'],
        MoneyAccount::class => ['account', ['created', 'updated', 'deleted'], 'name'],
        ExpenseCategory::class => ['expense category', ['created', 'updated', 'deleted'], 'name'],
        ShopSetting::class => ['shop settings', ['updated'], 'shop_name'],
        Quotation::class => ['quotation', ['created', 'updated', 'deleted'], 'quotation_no'],
        Sale::class => ['sale', ['created'], 'invoice_no'],
        SaleReturn::class => ['sale return', ['created'], 'return_no'],
        Purchase::class => ['purchase', ['created'], 'purchase_no'],
        PurchaseOrder::class => ['purchase order', ['created', 'updated'], 'order_no'],
        PurchaseRequest::class => ['purchase request', ['created', 'updated', 'deleted'], 'request_no'],
        PurchaseReturn::class => ['purchase return', ['created'], 'return_no'],
        PurchaseVoid::class => ['purchase correction', ['created'], 'reason'],
        TimedPrice::class => ['timed price', ['created', 'updated', 'deleted'], 'name'],
        CompanyScheme::class => ['company scheme', ['created', 'updated'], 'name'],
        SchemeClaim::class => ['scheme claim', ['created'], null],
        LedgerHead::class => ['accounting head', ['created', 'updated'], 'name'],
        JournalEntry::class => ['accounting entry', ['created'], 'entry_no'],
        AccountNote::class => ['credit / debit note', ['created'], 'note_no'],
        Cheque::class => ['cheque', ['created', 'updated'], 'cheque_no'],
        StockAdjustment::class => ['stock adjustment', ['created'], 'adjustment_no'],
        AccountEntry::class => ['money entry', ['created'], null],
        CustomerLedger::class => ['customer ledger', ['created'], null],
        CashSession::class => ['cash drawer', ['created', 'updated'], null],
        CashMovement::class => ['cash in / out', ['created'], null],
        CashAdjustment::class => ['day correction', ['created'], null],
    ];

    /** Never written to the log (secrets, bookkeeping, and stock, which has its own history). */
    private const HIDDEN = [
        'id', 'uuid', 'created_at', 'updated_at', 'password', 'remember_token', 'recovery_code', 'open_marker',
        'origin_device', 'is_remote', 'quantity_synced', 'quantity',
    ];

    private static bool $paused = false;

    public static function register(): void
    {
        foreach (self::WATCH as $class => [, $events]) {
            foreach ($events as $event) {
                $class::{$event}(fn (Model $m) => self::fromModel($event, $m));
            }
        }
    }

    /** Run something without logging it (e.g. a big import that is logged once as a whole). */
    public static function quietly(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    private static function fromModel(string $event, Model $m): void
    {
        [$type, , $labelField] = self::WATCH[$m::class];
        $changes = [];

        if ($event === 'updated') {
            foreach (array_keys($m->getChanges()) as $field) {
                $new = $m->getAttribute($field);   // with its cast, like the old value
                if (in_array($field, self::HIDDEN, true) || str_ends_with($field, '_synced_at')) {
                    continue;
                }
                $changes[$field] = [self::short($m->getOriginal($field)), self::short($new)];
            }

            if ($changes === []) {
                return;   // e.g. only the stock moved (a sale): that has its own history
            }
        }

        if ($event === 'created') {
            $changes = self::summary($m);
        }

        self::record($event, $type, $m->getAttribute('uuid'), self::label($m, $labelField), $changes);
    }

    /** A few useful facts about a new money record, so the log reads well on its own. */
    private static function summary(Model $m): array
    {
        $keep = ['total', 'amount', 'type', 'payment_method', 'refund_total', 'reason', 'category', 'note',
            'selling_price', 'purchase_price', 'quantity', 'value', 'opening_cash', 'customer_name'];
        $out = [];

        foreach ($keep as $field) {
            $value = $m->getAttribute($field);
            if ($value !== null && $value !== '' && array_key_exists($field, $m->getAttributes())) {
                $out[$field] = [null, self::short($field === 'payment_method' ? (MoneyAccount::methodNames()[$value] ?? $value) : $value)];
            }
        }

        return $out;
    }

    private static function label(Model $m, ?string $field): string
    {
        if ($field) {
            return (string) $m->getAttribute($field);
        }

        return match (true) {
            $m instanceof AccountEntry => Str::headline((string) $m->type).' '.number_format(abs((float) $m->amount), 2),
            $m instanceof CustomerLedger => Str::headline((string) $m->type).' · '.($m->customer?->name ?? 'customer'),
            $m instanceof CashSession => 'Day '.($m->opened_at?->format('d M Y') ?? '').' ('.$m->status.')',
            $m instanceof CashMovement => ($m->type === CashMovement::IN ? 'Cash in ' : 'Cash out ').number_format((float) $m->amount, 2),
            $m instanceof CashAdjustment => 'Day '.($m->session?->opened_at?->format('d M Y') ?? '').' corrected by '.number_format((float) $m->amount, 2),
            default => class_basename($m),
        };
    }

    private static function short(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }
        if (is_array($value)) {
            $value = json_encode($value);
        }

        return is_string($value) ? Str::limit($value, 120) : $value;
    }

    /** Write one entry. $changes: field => [old, new]. */
    public static function record(string $action, ?string $type = null, ?string $subjectUuid = null, ?string $label = null, array $changes = [], ?User $user = null): void
    {
        if (self::$paused) {
            return;
        }

        $user ??= Auth::user();

        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'System',
                'action' => $action,
                'subject_type' => $type,
                'subject_uuid' => $subjectUuid,
                'subject_label' => $label !== null ? Str::limit($label, 250) : null,
                'details' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
                'device' => DeviceIdentity::code(),
                'logged_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);   // the log must never stop the real work
        }
    }
}
