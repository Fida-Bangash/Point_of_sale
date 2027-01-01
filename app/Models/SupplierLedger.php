<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of a supplier's account. Positive amount = the shop owes the supplier more (opening balance,
 * a purchase on credit); negative = the shop owes less (a payment, goods sent back).
 */
#[Fillable(['supplier_id', 'user_id', 'type', 'amount', 'ref_type', 'ref_uuid', 'note', 'entry_date'])]
class SupplierLedger extends Model
{
    use Syncable;

    protected $table = 'supplier_ledger';

    public const TYPE_OPENING = 'opening';    // + what the shop already owed from the old records

    public const TYPE_PURCHASE = 'purchase';   // + goods bought

    public const TYPE_PAYMENT = 'payment';    // - money paid to the supplier

    public const TYPE_RETURN = 'return';     // - goods sent back

    public const TYPE_REFUND = 'refund';     // + money the supplier handed back for returned goods

    public const TYPE_NOTE = 'note';       // +/- a credit or debit note

    public const TYPE_SCHEME = 'scheme';     // - a company scheme claim taken off the account

    public const TYPE_CORRECTION = 'correction'; // - a purchase that was entered wrongly, taken off again

    public const TYPES = [
        self::TYPE_OPENING => 'Opening balance',
        self::TYPE_PURCHASE => 'Purchase',
        self::TYPE_PAYMENT => 'Payment',
        self::TYPE_RETURN => 'Goods returned',
        self::TYPE_REFUND => 'Refund received',
        self::TYPE_NOTE => 'Credit / debit note',
        self::TYPE_SCHEME => 'Scheme claim',
        self::TYPE_CORRECTION => 'Purchase corrected',
    ];

    public const SYNC_COLUMNS = ['type', 'amount', 'ref_type', 'ref_uuid', 'note', 'entry_date'];

    public const APPEND_ONLY = true;

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Supplier ledger entries cannot be edited. Add a new entry instead.');
        });

        static::deleting(function () {
            throw new LogicException('Supplier ledger entries cannot be deleted. Add a new entry instead.');
        });
    }

    public function syncRelations(): array
    {
        return [
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    /** A ledger line is useless without its supplier: wait for it instead of saving an empty key. */
    protected function requiredSyncParents(): array
    {
        return ['supplier_id'];
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'entry_date' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', (string) $this->type)));
    }
}
