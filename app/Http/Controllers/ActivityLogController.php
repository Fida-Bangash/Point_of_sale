<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Who changed what, on every PC of the shop. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'from'    => ['nullable', 'date_format:Y-m-d'],
            'to'      => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer'],
            'action'  => ['nullable', 'string', 'max:30'],
            'type'    => ['nullable', 'string', 'max:40'],
            'q'       => ['nullable', 'string', 'max:100'],
        ]);
        $f += ['from' => now()->subDays(6)->toDateString(), 'to' => now()->toDateString()];

        $logs = ActivityLog::query()
            ->whereBetween('logged_at', [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'])
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('subject_type', $t))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('subject_label', 'like', "%{$s}%")->orWhere('details', 'like', "%{$s}%")))
            ->orderByDesc('logged_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('pages.activity-log', [
            'logs'    => $logs,
            'filters' => $f,
            'users'   => User::query()->orderBy('name')->get(['id', 'name']),
            'types'   => collect(ActivityLogger::WATCH)->map(fn ($w) => $w[0])->push('user')->unique()->sort()->values(),
        ]);
    }

    /** "selling_price" -> "Selling price" */
    public static function fieldLabel(string $field): string
    {
        return Str::ucfirst(str_replace(['_id', '_'], ['', ' '], $field));
    }
}
