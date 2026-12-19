<?php

namespace App\Http\Controllers;

use App\Models\PurchaseReturn;
use App\Models\ShopSetting;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Every return of goods to suppliers, across all purchases. */
class PurchaseReturnController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'supplier_id' => ['nullable', 'integer'],
            'reason'      => ['nullable', Rule::in(array_keys(PurchaseReturn::REASONS))],
        ]);

        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to   = $filters['to'] ?? now()->toDateString();

        $returns = PurchaseReturn::query()
            ->with(['purchase:id,purchase_no,bill_no', 'supplier:id,name', 'user:id,name', 'account:id,name', 'items:id,purchase_return_id,product_name,quantity'])
            ->whereBetween('returned_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['reason'] ?? null, fn ($q, $r) => $q->where('reason', $r))
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->get();

        return view('pages.purchase-returns', [
            'returns'   => $returns,
            'byReason'  => $returns->groupBy('reason')->map(fn ($g) => ['count' => $g->count(), 'total' => round((float) $g->sum('total'), 2)]),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'filters'   => [
                'from' => $from, 'to' => $to,
                'supplier_id' => $filters['supplier_id'] ?? null, 'reason' => $filters['reason'] ?? null,
            ],
            'shop'      => ShopSetting::current(),
        ]);
    }
}
