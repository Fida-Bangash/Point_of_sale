@extends('layouts.app')
@section('title', __('Cash Drawer'))
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ __('Cash Drawer') }}</h4>
                <h6>{{ __('Daily cash and day close') }}</h6>
            </div>
            @can('cash.history')
                <a href="{{ route('cash-history') }}" class="btn btn-outline-primary">{{ __('Day close history') }}</a>
            @endcan
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($others->isNotEmpty())
            <div class="card" style="max-width: 720px;">
                <div class="card-body">
                    <h5 class="mb-2">{{ __('The shop\'s day is open') }}</h5>
                    @foreach ($others as $o)
                    <div>{!! __('Opened by <b>:opener</b> on another PC, :opened_at. Opening cash :opening_cash.', ['opener' => e($o->opener?->name ?? __('another PC')), 'opened_at' => e($o->opened_at->translatedFormat('d M Y, h:i A')), 'opening_cash' => e($shop->money($o->opening_cash))]) !!}</div>
                    @endforeach
                    <div class="text-muted small mt-2">
                        @if ($session)
                            {{ __('The figures below are the cash taken on this PC only. Close this PC\'s drawer too at the end of the day.') }}
                        @else
                            {{ __('You can sell on this PC now. Its own drawer starts at 0 with the first sale. If there is already cash in it, enter the amount below first.') }}
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if (! $session)
            {{-- ===== No open day: start one ===== --}}
            <div class="card" style="max-width: 520px;">
                <div class="card-body">
                    <h5 class="mb-3">{{ $others->isNotEmpty() ? __('Start this PC\'s drawer') : __('Start the day') }}</h5>
                    @if ($lastClosed)
                        <p class="text-muted small">
                            {{ __('Last day closed with :counted_cash counted (:closed_at).', ['counted_cash' => $shop->money($lastClosed->counted_cash), 'closed_at' => $lastClosed->closed_at->translatedFormat('d M Y, h:i A')]) }}
                        </p>
                    @endif
                    <form method="POST" action="{{ route('cash-drawer.open') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ __('Opening cash in drawer') }}</label>
                            <input type="number" step="0.01" min="0" name="opening_cash" class="form-control"
                                   value="{{ old('opening_cash', $lastClosed?->counted_cash ?? 0) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Note (optional)') }}</label>
                            <input type="text" name="opening_note" maxlength="500" class="form-control" value="{{ old('opening_note') }}">
                        </div>
                        <button class="btn btn-primary">{{ $others->isNotEmpty() ? __('Open drawer') : __('Open day') }}</button>
                    </form>
                </div>
            </div>
        @else
            {{-- ===== Day is open ===== --}}
            <p class="text-muted">
                {{ __('Opened :opened_at', ['opened_at' => $session->opened_at->translatedFormat('d M Y, h:i A')]) }}
                @if ($session->opener) {{ __('by :opener', ['opener' => $session->opener->name]) }} @endif
            </p>

            <div class="row">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">{{ __('Expected cash right now') }}</h5></div>
                        <div class="card-body">
                            @include('partials.cash-summary', ['summary' => $summary, 'shop' => $shop])
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">{{ __('Cash movements') }}</h5></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('cash-drawer.movements.store') }}" class="row g-2 mb-3">
                                @csrf
                                <div class="col-md-3">
                                    <select name="type" class="form-select" required>
                                        <option value="in">{{ __('Cash in') }}</option>
                                        <option value="out">{{ __('Cash out') }}</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="{{ __('Amount') }}" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="reason" maxlength="255" class="form-control" placeholder="{{ __('Reason') }}" required>
                                </div>
                                <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">{{ __('Add') }}</button></div>
                            </form>

                            <table class="table table-sm mb-0">
                                <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Type') }}</th><th>{{ __('Reason') }}</th><th>{{ __('By') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                                <tbody>
                                @forelse ($movements as $m)
                                    <tr>
                                        <td>{{ $m->moved_at->format('h:i A') }}</td>
                                        <td>{{ $m->type === 'in' ? __('In') : __('Out') }}</td>
                                        <td>{{ \App\Support\Language::note($m->reason) }}</td>
                                        <td>{{ $m->user?->name }}</td>
                                        <td class="text-end {{ $m->type === 'out' ? 'text-danger' : '' }}">{{ $shop->money($m->amount) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">{{ __('No manual movements yet.') }}</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">{{ __('Before you close: checklist') }}</h5>
                            @if ($warnings)<span class="day-status is-open">{{ __(':warnings to check', ['warnings' => $warnings]) }}</span>@else<span class="day-status">{{ __('All done') }}</span>@endif
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach ($checklist as $item)
                            <li class="list-group-item d-flex align-items-start gap-3">
                                <span class="day-status {{ $item['ok'] ? '' : 'is-open' }}">{{ $item['ok'] ? __('Done') : __('Check') }}</span>
                                <div class="flex-fill">
                                    <div class="fw-semibold">{{ $item['label'] }}</div>
                                    <div class="small {{ $item['ok'] ? 'text-muted' : '' }}">{{ $item['detail'] }}</div>
                                </div>
                                @if (! $item['ok'] && $item['url'])
                                <a href="{{ url($item['url']) }}" class="btn btn-sm btn-outline-primary text-nowrap">{{ $item['link'] }}</a>
                                @endif
                            </li>
                            @endforeach
                            <li class="list-group-item small text-muted">{{ __('Also: count the cash, note any cash in / out, and check today\'s expenses are entered.') }}</li>
                        </ul>
                    </div>

                    <div class="card border-primary">
                        <div class="card-header"><h5 class="mb-0">{{ __('Close the day') }}</h5></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('cash-drawer.close') }}"
                                  data-confirm="{{ __('Close the day? This cannot be undone.') }}">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Cash actually counted in the drawer') }}</label>
                                    <input type="number" step="0.01" min="0" name="counted_cash" id="counted" class="form-control" required>
                                    <div class="form-text" id="diff-hint">{{ __('Expected') }}: {{ $shop->money($summary['expected']) }}</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Note') }} <span class="text-muted">{{ __('(required if short or over)') }}</span></label>
                                    <textarea name="closing_note" rows="2" maxlength="500" class="form-control">{{ old('closing_note') }}</textarea>
                                </div>
                                @if ($warnings)
                                <input type="hidden" name="checklist_checked" value="0">
                                <label class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" name="checklist_checked" value="1" required>
                                    <span class="form-check-label">{{ __('I have gone through the checklist (:warnings point(s) left open are written in the closing note)', ['warnings' => $warnings]) }}</span>
                                </label>
                                @endif
                                <button class="btn btn-danger">{{ __('Close day') }}</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                (function () {
                    const expected = {{ (float) $summary['expected'] }};
                    const hint = document.getElementById('diff-hint');
                    document.getElementById('counted').addEventListener('input', function () {
                        const diff = Math.round((parseFloat(this.value || 0) - expected) * 100) / 100;
                        if (this.value === '') { hint.textContent = __('Expected: :amount', { amount: expected.toFixed(2) }); return; }
                        hint.textContent = diff === 0 ? __('Balanced.')
                            : __(diff < 0 ? 'Short by :amount' : 'Over by :amount', { amount: Math.abs(diff).toFixed(2) });
                        hint.className = 'form-text ' + (diff === 0 ? 'text-success' : 'text-danger');
                    });
                })();
            </script>
        @endif
    </div>
</div>
@endsection