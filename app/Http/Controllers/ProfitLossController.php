<?php

namespace App\Http\Controllers;

use App\Models\ShopSetting;
use App\Services\ProfitLossService;
use Illuminate\Http\Request;

class ProfitLossController extends Controller
{
    public function __invoke(Request $request, ProfitLossService $profitLoss)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return view('pages.profit-and-loss', [
            'shop' => ShopSetting::current(),
            'pl'   => $profitLoss->forPeriod(
                $data['from'] ?? now()->startOfMonth()->toDateString(),
                $data['to'] ?? now()->toDateString(),
            ),
        ]);
    }
}
