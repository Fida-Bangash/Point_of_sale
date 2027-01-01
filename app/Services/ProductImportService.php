<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Products from an Excel / CSV sheet.
 *
 * First check() reads every row and says what would happen (new, update, error) without saving anything.
 * Then apply() saves the good rows. A product already in the shop is found by SKU, then barcode, then name;
 * its details and rates are updated, but never its stock (stock changes go through Stock Adjustment).
 */
class ProductImportService
{
    public const MAX_ROWS = 5000;

    /** Column => the headings that mean it (lower case, spaces and _ ignored). */
    public const COLUMNS = [
        'name' => ['name', 'product', 'productname', 'item', 'itemname'],
        'sku' => ['sku', 'code', 'itemcode', 'productcode'],
        'barcode' => ['barcode', 'bar code', 'ean', 'upc'],
        'category' => ['category', 'categoryname', 'group'],
        'subcategory' => ['subcategory', 'subcategoryname', 'subgroup'],
        'brand' => ['brand', 'brandname', 'company'],
        'unit' => ['unit', 'uom'],
        'purchase_price' => ['purchaseprice', 'purchaserate', 'cost', 'costprice', 'buyingprice', 'buyprice'],
        'selling_price' => ['sellingprice', 'sellingrate', 'saleprice', 'salerate', 'price', 'rate', 'retailprice'],
        'quantity' => ['quantity', 'qty', 'stock', 'openingstock'],
        'alert_quantity' => ['alertquantity', 'alertqty', 'alert', 'reorderlevel', 'minstock', 'lowstock'],
        'active' => ['active', 'isactive', 'status'],
    ];

    /**
     * @param  list<list<string>>  $sheet
     * @return array{rows: list<array>, missing: list<string>, counts: array{new:int, update:int, error:int, same:int}}
     */
    public function check(array $sheet): array
    {
        $sheet = array_values(array_filter($sheet, fn ($r) => implode('', $r) !== ''));

        if ($sheet === []) {
            return ['rows' => [], 'missing' => ['name', 'selling_price'], 'counts' => ['new' => 0, 'update' => 0, 'error' => 0, 'same' => 0]];
        }

        $map = $this->headings(array_shift($sheet));
        $missing = array_values(array_diff(['name'], array_keys($map)));

        if ($missing !== []) {
            return ['rows' => [], 'missing' => $missing, 'counts' => ['new' => 0, 'update' => 0, 'error' => 0, 'same' => 0]];
        }

        $sheet = array_slice($sheet, 0, self::MAX_ROWS);
        $seen = [];
        $rows = [];

        $bySku = Product::query()->whereNotNull('sku')->pluck('id', 'sku')->mapWithKeys(fn ($id, $k) => [mb_strtolower($k) => $id]);
        $byBarcode = Product::query()->whereNotNull('barcode')->pluck('id', 'barcode')->mapWithKeys(fn ($id, $k) => [(string) $k => $id]);
        $byName = Product::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $k) => [mb_strtolower(trim($k)) => $id]);
        $products = Product::query()->get()->keyBy('id');

        foreach ($sheet as $i => $cells) {
            $line = $i + 2;   // the heading is line 1
            $v = [];

            foreach ($map as $col => $index) {
                $v[$col] = trim((string) ($cells[$index] ?? ''));
            }

            $row = ['line' => $line, 'values' => $v, 'errors' => [], 'action' => 'new', 'product_id' => null, 'changes' => []];

            if ($v['name'] === '') {
                $row['errors'][] = __('Name is empty.');
            } elseif (mb_strlen($v['name']) > 255) {
                $row['errors'][] = __('Name is longer than 255 letters.');
            }

            foreach (['purchase_price', 'selling_price', 'quantity', 'alert_quantity'] as $num) {
                if (isset($v[$num]) && $v[$num] !== '') {
                    $clean = str_replace([',', ' '], '', $v[$num]);

                    if (! is_numeric($clean) || (float) $clean < 0 || (float) $clean > 9999999999) {
                        $row['errors'][] = __(':column ":value" is not a number of 0 or more.', ['column' => __(str_replace('_', ' ', ucfirst($num))), 'value' => $v[$num]]);
                    } else {
                        $row['values'][$num] = $clean;
                    }
                }
            }

            foreach (['sku' => 100, 'barcode' => 100, 'category' => 255, 'subcategory' => 255, 'brand' => 255, 'unit' => 255] as $col => $max) {
                if (isset($v[$col]) && mb_strlen($v[$col]) > $max) {
                    $row['errors'][] = __(':column is too long.', ['column' => __($col === 'subcategory' ? 'Sub category' : ucfirst($col))]);
                }
            }

            // Which product is this? SKU first, then barcode, then the exact name.
            $sku = isset($v['sku']) && $v['sku'] !== '' ? strtoupper($v['sku']) : null;
            $barcode = isset($v['barcode']) && $v['barcode'] !== '' ? $v['barcode'] : null;
            $id = ($sku ? $bySku[mb_strtolower($sku)] ?? null : null)
                ?? ($barcode ? $byBarcode[$barcode] ?? null : null)
                ?? ($v['name'] !== '' ? $byName[mb_strtolower($v['name'])] ?? null : null);

            // The same product twice in the sheet.
            foreach (array_filter(['sku:'.$sku => $sku, 'barcode:'.$barcode => $barcode, 'name:'.mb_strtolower($v['name']) => $v['name']]) as $key => $_) {
                if (isset($seen[$key])) {
                    $row['errors'][] = match (strstr($key, ':', true)) {
                        'sku' => __('Same sku as line :line.', ['line' => $seen[$key]]),
                        'barcode' => __('Same barcode as line :line.', ['line' => $seen[$key]]),
                        default => __('Same name as line :line.', ['line' => $seen[$key]]),
                    };
                    break;
                }
            }
            foreach (array_filter(['sku:'.$sku => $sku, 'barcode:'.$barcode => $barcode, 'name:'.mb_strtolower($v['name']) => $v['name']]) as $key => $_) {
                $seen[$key] ??= $line;
            }

            if ($id) {
                $product = $products[$id];
                $row['action'] = 'update';
                $row['product_id'] = $id;

                // A SKU or barcode that belongs to another product would clash.
                if ($sku && ($bySku[mb_strtolower($sku)] ?? $id) !== $id) {
                    $row['errors'][] = __('SKU :sku belongs to another product.', ['sku' => $sku]);
                }
                if ($barcode && ($byBarcode[$barcode] ?? $id) !== $id) {
                    $row['errors'][] = __('Barcode :barcode belongs to another product.', ['barcode' => $barcode]);
                }

                $row['changes'] = $this->changes($product, $row['values']);

                if ($row['changes'] === [] && $row['errors'] === []) {
                    $row['action'] = 'same';
                }
            } else {
                if ($sku && isset($bySku[mb_strtolower($sku)])) {
                    $row['errors'][] = __('SKU :sku belongs to another product.', ['sku' => $sku]);
                }
                if ($barcode && isset($byBarcode[$barcode])) {
                    $row['errors'][] = __('Barcode :barcode belongs to another product.', ['barcode' => $barcode]);
                }
                if (! isset($row['values']['selling_price']) || $row['values']['selling_price'] === '' || (float) $row['values']['selling_price'] <= 0) {
                    $row['errors'][] = __('A new product needs a selling price above 0.');
                }
            }

            if ($row['errors'] !== []) {
                $row['action'] = 'error';
            }

            $rows[] = $row;
        }

        $counts = ['new' => 0, 'update' => 0, 'error' => 0, 'same' => 0];
        foreach ($rows as $r) {
            $counts[$r['action']]++;
        }

        return ['rows' => $rows, 'missing' => [], 'counts' => $counts];
    }

    /**
     * Save the rows check() found good. Categories, brands and units that do not exist yet are created.
     *
     * @return array{created:int, updated:int}
     */
    public function apply(array $checked): array
    {
        return DB::transaction(function () use ($checked) {
            $created = 0;
            $updated = 0;

            foreach ($checked['rows'] as $row) {
                if (! in_array($row['action'], ['new', 'update'], true)) {
                    continue;
                }

                $v = $row['values'];

                if ($row['action'] === 'update') {
                    $product = Product::query()->lockForUpdate()->find($row['product_id']);

                    if (! $product) {
                        continue;
                    }

                    $product->fill($this->attributes($v, false, product: $product));
                    $product->priceSource = 'import';

                    if ($product->isDirty()) {
                        $product->save();
                        $updated++;
                    }

                    continue;
                }

                $product = Product::create($this->attributes($v, true));

                if (! $product->sku) {
                    $product->update(['sku' => 'SKU-'.str_pad((string) $product->id, 6, '0', STR_PAD_LEFT)]);
                }

                $created++;
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /** What would change on an existing product, as "field: old → new". */
    private function changes(Product $p, array $v): array
    {
        $out = [];

        foreach ($this->attributes($v, false, dryRun: true, product: $p) as $col => $new) {
            $old = $p->{$col};

            $differs = match ($col) {
                'purchase_price', 'selling_price', 'alert_quantity' => round((float) $old, 3) !== round((float) $new, 3),
                'is_active' => (bool) $old !== (bool) $new,
                'subcategory_id' => $new === null || (int) $old !== $new,
                default => (string) $old !== (string) $new,
            };

            if ($differs) {
                $label = ['category_id' => 'category', 'subcategory_id' => 'sub category', 'brand_id' => 'brand', 'unit_id' => 'unit'][$col] ?? $col;
                $show = fn ($x, bool $isNew = false) => match ($col) {
                    'category_id' => $x ? Category::query()->whereKey($x)->value('name') : ($v['category'] ?? ''),
                    'subcategory_id' => $x ? Subcategory::query()->whereKey($x)->value('name') : ($isNew ? ($v['subcategory'] ?? '') : ''),
                    'brand_id' => $x ? Brand::query()->whereKey($x)->value('name') : ($v['brand'] ?? ''),
                    'unit_id' => $x ? Unit::query()->whereKey($x)->value('name') : ($v['unit'] ?? ''),
                    'is_active' => $x ? __('active') : __('inactive'),
                    default => (string) $x,
                };
                $out[] = __(str_replace('_', ' ', $label)).': '.($show($old) ?: '-').' → '.($show($new, true) ?: '-');
            }
        }

        return $out;
    }

    /**
     * The product columns a row sets. Empty cells are left out, so they never wipe what is already there.
     * In a dry run, missing categories, brands and units are not created (their id is null).
     */
    private function attributes(array $v, bool $new, bool $dryRun = false, ?Product $product = null): array
    {
        $a = [];

        if ($v['name'] !== '') {
            $a['name'] = $v['name'];
        }
        if (($v['sku'] ?? '') !== '') {
            $a['sku'] = strtoupper($v['sku']);
        }
        if (($v['barcode'] ?? '') !== '') {
            $a['barcode'] = $v['barcode'];
        }
        if (($v['category'] ?? '') !== '' || $new) {
            $a['category_id'] = $this->category($v['category'] ?? '', $dryRun);
        }
        if (($v['subcategory'] ?? '') !== '') {
            // Under the category of this row, or the one the product already has
            $a['subcategory_id'] = $this->subcategory($v['subcategory'], $a['category_id'] ?? $product?->category_id, $dryRun);
        }
        if (($v['brand'] ?? '') !== '') {
            $a['brand_id'] = $this->brand($v['brand'], $dryRun);
        }
        if (($v['unit'] ?? '') !== '' || $new) {
            $a['unit_id'] = $this->unit($v['unit'] ?? '', $dryRun);
        }
        foreach (['purchase_price', 'selling_price', 'alert_quantity'] as $col) {
            if (($v[$col] ?? '') !== '') {
                $a[$col] = $col === 'alert_quantity' ? round((float) $v[$col], 3) : round((float) $v[$col], 2);
            }
        }
        if (($v['active'] ?? '') !== '') {
            $a['is_active'] = ! in_array(mb_strtolower($v['active']), ['0', 'no', 'false', 'inactive', 'n'], true);
        }

        if ($new) {
            $a += ['purchase_price' => 0, 'alert_quantity' => 5, 'is_active' => true];
            // Opening stock is only set when the product is new.
            $a['quantity'] = ($v['quantity'] ?? '') !== '' ? round((float) $v['quantity'], 3) : 0;
        }

        return $a;
    }

    private function category(string $name, bool $dryRun): ?int
    {
        $name = $name !== '' ? $name : 'General';
        $id = Category::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');

        if ($id || $dryRun) {
            return $id;
        }

        return Category::create(['name' => $name, 'slug' => $this->slug(Category::class, $name), 'is_active' => true])->id;
    }

    private function subcategory(string $name, ?int $categoryId, bool $dryRun): ?int
    {
        $id = $categoryId ? Subcategory::query()->where('category_id', $categoryId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id') : null;

        if ($id || $dryRun) {
            return $id;
        }

        return Subcategory::create(['category_id' => $categoryId, 'name' => $name, 'is_active' => true])->id;
    }

    private function brand(string $name, bool $dryRun): ?int
    {
        $id = Brand::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');

        if ($id || $dryRun) {
            return $id;
        }

        return Brand::create(['name' => $name, 'slug' => $this->slug(Brand::class, $name), 'is_active' => true])->id;
    }

    private function unit(string $name, bool $dryRun): ?int
    {
        if ($name === '') {
            return Unit::query()->where('is_active', true)->orderBy('id')->value('id') ?? ($dryRun ? null : Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true])->id);
        }

        $id = Unit::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->orWhereRaw('LOWER(short_name) = ?', [mb_strtolower($name)])->value('id');

        if ($id || $dryRun) {
            return $id;
        }

        $short = mb_substr($name, 0, 20);
        while (Unit::query()->where('short_name', $short)->exists()) {
            $short = mb_substr($name, 0, 16).Str::random(4);
        }

        return Unit::create(['name' => $name, 'short_name' => $short, 'is_active' => true])->id;
    }

    private function slug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $n = 2;

        while ($model::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /** @return array<string,int> column => index in the row */
    private function headings(array $heading): array
    {
        $map = [];

        foreach ($heading as $i => $h) {
            $key = preg_replace('/[\s_\-\.\(\)\*]+/', '', mb_strtolower(trim((string) $h)));

            foreach (self::COLUMNS as $col => $names) {
                if (! isset($map[$col]) && in_array($key, array_map(fn ($n) => str_replace(' ', '', $n), $names), true)) {
                    $map[$col] = $i;
                    break;
                }
            }
        }

        return $map;
    }
}
