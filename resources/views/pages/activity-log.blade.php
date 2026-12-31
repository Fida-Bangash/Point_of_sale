@extends('layouts.app')
@section('title', 'Activity Log')

@push('styles')
@include('partials.report-styles')
<style>
    .al-act { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; background: #f3f4f6; color: #374151; }
    .al-act.created { background: #e7f6ec; color: #067647; }
    .al-act.updated { background: #e8f1fd; color: #175cd3; }
    .al-act.deleted { background: #fde8e8; color: #b42318; }
    .al-act.login, .al-act.logout { background: #f1e8fd; color: #6941c6; }
    .al-act.permissions { background: #fff4e5; color: #b54708; }
    .al-changes { margin: 0; padding: 0; list-style: none; font-size: 12px; }
    .al-changes .old { color: #b42318; text-decoration: line-through; }
    .al-changes .new { color: #067647; font-weight: 600; }
    .al-act.pin_failed { background: #fde8e8; color: #b42318; }
    .al-act.pin_login { background: #f1e8fd; color: #6941c6; }
    .al-sub { display: block; color: #6b7280; font-size: 12px; }
    .al-tabs a { display: inline-flex; align-items: center; gap: 6px; }
    .al-tabs a svg { width: 14px; height: 14px; }
    .al-tabs a b { font-size: 11px; font-weight: 700; opacity: .75; }
    .al-tabs a.al-none:not(.active) { opacity: .55; }
    .al-day td { background: #f7f8fa; font-weight: 700; font-size: 12.5px; color: #374151; }
</style>
@endpush

@section('content')
@php $field = [\App\Http\Controllers\ActivityLogController::class, 'fieldLabel']; @endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Activity Log</h4>
            <h6>Who changed what, on every PC of the shop</h6>
        </div>
    </div>

    @php
        $tab = fn (?string $key) => route('activity-log', array_filter(array_merge(request()->except(['section', 'type', 'page']), ['section' => $key]), fn ($v) => $v !== null && $v !== ''));
        $tabs = collect(\App\Models\ActivityLog::SECTIONS)->map(fn ($s) => [$s[0], $s[1]]);
        if (($counts['other'] ?? 0) > 0 || $section === 'other') { $tabs['other'] = ['Other', 'more-horizontal']; }
    @endphp
    <div class="rp-tabs al-tabs" role="navigation" aria-label="Sections">
        <a href="{{ $tab(null) }}" class="{{ $section ? '' : 'active' }}"><i data-feather="list"></i>All <b>{{ number_format(array_sum($counts)) }}</b></a>
        @foreach($tabs as $key => [$name, $icon])
        <a href="{{ $tab($key) }}" class="{{ $section === $key ? 'active' : '' }} {{ empty($counts[$key]) ? 'al-none' : '' }}"><i data-feather="{{ $icon }}"></i>{{ $name }} <b>{{ number_format($counts[$key] ?? 0) }}</b></a>
        @endforeach
    </div>

    <div class="card"><div class="card-body">
        <form class="row g-2">
            @if($section)<input type="hidden" name="section" value="{{ $section }}">@endif
            <input type="hidden" name="per" value="{{ $logs->perPage() }}">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To"></div>
            <div class="col-md-2"><select name="user_id" class="form-select" aria-label="Who">
                <option value="">Everyone</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected((int) ($filters['user_id'] ?? 0) === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="action" class="form-select" aria-label="What">
                <option value="">Every action</option>
                @foreach(\App\Models\ActivityLog::ACTIONS as $k => $label)<option value="{{ $k }}" @selected(($filters['action'] ?? '') === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="type" class="form-select" aria-label="On">
                <option value="">All types</option>
                @foreach($types as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? '') === $t)>{{ ucfirst($t) }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search name, invoice …"></div>
            <div class="col-12 d-flex justify-content-between align-items-center">
                @include('partials.report-quick-dates')
                <button class="btn btn-primary">Show</button>
            </div>
        </form>
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="card"><div class="card-body">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Time</th><th>Who</th><th>Did</th><th>What</th><th>Details</th></tr></thead>
                <tbody>
                @php $day = null; @endphp
                @forelse($logs as $log)
                    @if($day !== $log->logged_at?->toDateString())
                    @php $day = $log->logged_at?->toDateString(); @endphp
                    <tr class="al-day"><td colspan="5">{{ $log->logged_at?->isToday() ? 'Today, ' : ($log->logged_at?->isYesterday() ? 'Yesterday, ' : '') }}{{ $log->logged_at?->format('l d M Y') }}</td></tr>
                    @endif
                    <tr>
                        <td class="text-nowrap">{{ $log->logged_at?->format('h:i A') }}@if($log->device)<span class="al-sub">PC {{ $log->device }}</span>@endif</td>
                        <td>{{ $log->user_name ?? 'System' }}</td>
                        <td><span class="al-act {{ $log->action }}">{{ $log->actionLabel() }}</span></td>
                        <td>{{ $log->subject_label }}@if($log->subject_type)<span class="al-sub">{{ ucfirst($log->subject_type) }}</span>@endif</td>
                        <td>
                            @if($log->changeList())
                            <ul class="al-changes">
                                @foreach(array_slice($log->changeList(), 0, 8, true) as $name => [$old, $new])
                                <li>{{ $field($name) }}:
                                    @if($old !== null && $old !== '')<span class="old">{{ is_scalar($old) ? $old : json_encode($old) }}</span> → @endif
                                    <span class="new">{{ $new === null || $new === '' ? '(empty)' : (is_scalar($new) ? $new : json_encode($new)) }}</span></li>
                                @endforeach
                            </ul>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Nothing was changed in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links(data: ['sizes' => $sizes]) }}
    </div></div>
</div></div>
@endsection
