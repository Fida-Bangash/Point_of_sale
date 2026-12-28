<?php

namespace App\Http\Controllers;

use App\Models\HeldBillRecord;
use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Held bills of every PC of the shop. For looking only: a bill is finished on the PC that holds it. */
class HeldBillRecordController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'status'  => ['nullable', Rule::in(['all', ...array_keys(HeldBillRecord::STATUSES)])],
            'user_id' => ['nullable', 'integer'],
            'q'       => ['nullable', 'string', 'max:100'],
        ]);
        $status = $f['status'] ?? HeldBillRecord::HELD;

        $bills = HeldBillRecord::query()
            ->when($status !== 'all', fn ($q) => $q->inState($status))
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$s}%")
                ->orWhere('invoice_no', 'like', "%{$s}%")->orWhere('user_name', 'like', "%{$s}%")))
            ->orderByDesc('held_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $open = HeldBillRecord::query()->inState(HeldBillRecord::HELD);

        return view('pages.held-bills', [
            'shop'      => ShopSetting::current(),
            'bills'     => $bills,
            'status'    => $status,
            'filters'   => $f,
            'users'     => User::query()->orderBy('name')->get(['id', 'name']),
            'openCount' => (clone $open)->count(),
            'openTotal' => (clone $open)->sum('total'),
        ]);
    }
}
