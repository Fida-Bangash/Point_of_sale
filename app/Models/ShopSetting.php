<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'shop_name', 'phone', 'email', 'address', 'city', 'country', 'tax_number',
    'logo', 'currency_symbol', 'currency_code', 'receipt_footer',
    'tax_name', 'tax_rate', 'tax_mode', 'receipt_design',
])]
class ShopSetting extends Model
{
    use Syncable;


    public const SYNC_COLUMNS = [
        'code', 'shop_name', 'phone', 'email', 'address', 'city', 'country',
        'tax_number', 'logo', 'currency_symbol', 'currency_code', 'receipt_footer',
        'tax_name', 'tax_rate', 'tax_mode', 'receipt_design',
    ];

    /** How the printed receipt looks. Stored as JSON text in `receipt_design` (synced to every PC). */
    public const RECEIPT_DESIGN = [
        'title'          => '',          // e.g. "Cash Memo", printed under the shop details
        'header_text'    => '',          // e.g. "Wholesale & Retail", under the shop name
        'font_size'      => 'normal',    // small | normal | large
        'font'           => 'sans',      // sans (clear and simple) | mono (typewriter)
        'show_logo'      => true,
        'show_address'   => true,
        'show_phone'     => true,
        'show_tax_number' => true,
        'show_cashier'   => true,
        'show_customer'  => true,
        'show_barcode'   => true,        // the invoice number as a barcode, for quick returns
        'show_item_count' => true,
        'show_savings'   => true,        // "You saved Rs ..." when there was a discount
    ];

    public const RECEIPT_SWITCHES = [
        'show_logo' => 'Shop logo', 'show_address' => 'Address', 'show_phone' => 'Phone number',
        'show_tax_number' => 'Tax / NTN number', 'show_cashier' => 'Cashier name', 'show_customer' => 'Customer name',
        'show_barcode' => 'Invoice barcode (scan it for returns)', 'show_item_count' => 'Number of items',
        'show_savings' => '"You saved" line when there is a discount',
    ];

    /** The receipt design with every key present (missing keys take the defaults). */
    public function receiptDesign(): array
    {
        $saved = json_decode((string) $this->receipt_design, true);

        return self::cleanDesign(is_array($saved) ? $saved : []);
    }

    public static function cleanDesign(array $data): array
    {
        $d = array_merge(self::RECEIPT_DESIGN, array_intersect_key($data, self::RECEIPT_DESIGN));

        foreach (array_keys(self::RECEIPT_SWITCHES) as $k) {
            $d[$k] = filter_var($d[$k], FILTER_VALIDATE_BOOL);
        }

        $d['title']       = mb_substr(trim((string) $d['title']), 0, 40);
        $d['header_text'] = mb_substr(trim((string) $d['header_text']), 0, 100);
        $d['font_size']   = in_array($d['font_size'], ['small', 'normal', 'large'], true) ? $d['font_size'] : 'normal';
        $d['font']        = in_array($d['font'], ['mono', 'sans'], true) ? $d['font'] : 'sans';

        return $d;
    }

    public const TAX_OFF       = 'off';
    public const TAX_EXCLUSIVE = 'exclusive';   // added on top of the prices
    public const TAX_INCLUSIVE = 'inclusive';   // already inside the prices: only shown on the bill

    public const TAX_MODES = [
        self::TAX_OFF       => 'No tax',
        self::TAX_EXCLUSIVE => 'Added on top of the prices',
        self::TAX_INCLUSIVE => 'Already included in the prices',
    ];

    /** The tax for a new bill: [name, rate %, mode]. A rate of 0 means no tax. */
    public function tax(): array
    {
        $rate = round((float) $this->tax_rate, 2);
        $mode = $rate > 0 && array_key_exists((string) $this->tax_mode, self::TAX_MODES) ? (string) $this->tax_mode : self::TAX_OFF;

        return [$this->tax_name ?: 'Tax', $mode === self::TAX_OFF ? 0.0 : $rate, $mode];
    }

    public const NATURAL_KEY = ['code'];

    protected function casts(): array
    {
        return ['tax_rate' => 'decimal:2'];
    }

    public const DEFAULTS = [
        'shop_name'       => 'My Shop',
        'country'         => 'Pakistan',
        'currency_symbol' => 'Rs',
        'currency_code'   => 'PKR',
        'receipt_footer'  => 'Thank you for shopping with us!',
    ];

   
    public static function current(): self
    {
        return static::query()->first() ?? static::create(self::DEFAULTS);
    }

    public function logoUrl(): ?string
    {
        return $this->logo ? route('media', ['path' => $this->logo]) : null;
    }


    public function money(float|int|string|null $amount): string
    {
        return $this->currency_symbol . ' ' . number_format((float) $amount, 2);
    }

  
    public function fullAddress(): string
    {
        return collect([$this->address, $this->city, $this->country])
            ->filter()
            ->implode(', ');
    }
}
