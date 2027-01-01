<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Who changed what, on every PC of the shop. */
class ActivityLogController extends Controller
{
    private const SIZES = [25, 50, 100];

    public function index(Request $request)
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:30'],
            'section' => ['nullable', Rule::in([...array_keys(ActivityLog::SECTIONS), ActivityLog::OTHER])],
            'type' => ['nullable', 'string', 'max:40'],
            'per' => ['nullable', Rule::in(self::SIZES)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $f += ['from' => now()->subDays(6)->toDateString(), 'to' => now()->toDateString()];

        // Everything but the section and the type: the number beside each section counts these
        $base = ActivityLog::query()
            ->whereBetween('logged_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('subject_label', 'like', "%{$s}%")->orWhere('details', 'like', "%{$s}%")));

        $counts = [];
        foreach ((clone $base)->toBase()->selectRaw('subject_type, COUNT(*) AS n')->groupBy('subject_type')->get() as $row) {
            $key = ActivityLog::sectionOf($row->subject_type);
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->n;
        }

        $section = $f['section'] ?? null;
        $types = $section ? (ActivityLog::SECTIONS[$section][2] ?? []) : array_merge(...array_column(ActivityLog::SECTIONS, 2));

        // A type of another section is left over from before the section was changed
        if (! in_array($f['type'] ?? null, $types, true)) {
            $f['type'] = null;
        }

        $logs = $base
            ->when($section, fn ($q, $s) => $q->inSection($s))
            ->when($f['type'], fn ($q, $t) => $q->where('subject_type', $t))
            ->orderByDesc('logged_at')->orderByDesc('id')
            ->paginate((int) ($f['per'] ?? 50))->withQueryString();

        return view('pages.activity-log', [
            'logs' => $logs,
            'filters' => $f,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'types' => collect($types)->sort()->values(),
            'section' => $section,
            'counts' => $counts,
            'sizes' => self::SIZES,
        ]);
    }

    /** "selling_price" -> "Selling price" */
    public static function fieldLabel(string $field): string
    {
        return __(Str::ucfirst(str_replace(['_id', '_'], ['', ' '], $field)));
    }
}
