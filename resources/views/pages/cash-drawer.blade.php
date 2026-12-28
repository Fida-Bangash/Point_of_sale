@extends('layouts.app')
@section('title', 'Cash Drawer')
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>Cash Drawer</h4>
                <h6>Daily cash and day close</h6>
            </div>
            @can('cash.history')
                <a href="{{ route('cash-history') }}" class="btn btn-outline-primary">Day close history</a>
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
                    <h5 class="mb-2">The shop's day is open</h5>
                    @foreach ($others as $o)
                    <div>Opened by <b>{{ $o->opener?->name ?? 'another PC' }}</b> on another PC, {{ $o->opened_at->format('d M Y, h:i A') }}. Opening cash {{ $shop->money($o->opening_cash) }}.</div>
                    @endforeach
                    <div class="text-muted small mt-2">
                        @if ($session)
                            The figures below are the cash taken on this PC only. Close this PC's drawer too at the end of the day.
                        @else
                            You can sell on this PC now. Its own drawer starts at 0 with the first sale. If there is already cash in it, enter the amount below first.
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if (! $session)
            {{-- ===== No open day: start one ===== --}}
            <div class="card" style="max-width: 520px;">
                <div class="card-body">
                    <h5 class="mb-3">{{ $others->isNotEmpty() ? "Start this PC's drawer" : 'Start the day' }}</h5>
                    @if ($lastClosed)
                        <p class="text-muted small">
                            Last day closed with {{ $shop->money($lastClosed->counted_cash) }} counted
                            ({{ $lastClosed->closed_at->format('d M Y, h:i A') }}).
                        </p>
                    @endif
                    <form method="POST" action="{{ route('cash-drawer.open') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Opening cash in drawer</label>
                            <input type="number" step="0.01" min="0" name="opening_cash" class="form-control"
                                   value="{{ old('opening_cash', $lastClosed?->counted_cash ?? 0) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Note (optional)</label>
                            <input type="text" name="opening_note" maxlength="500" class="form-control" value="{{ old('opening_note') }}">
                        </div>
                        <button class="btn btn-primary">{{ $others->isNotEmpty() ? 'Open drawer' : 'Open day' }}</button>
                    </form>
                </div>
            </div>
        @else
            {{-- ===== Day is open ===== --}}
            <p class="text-muted">
                Opened {{ $session->opened_at->format('d M Y, h:i A') }}
                @if ($session->opener) by {{ $session->opener->name }} @endif
            </p>

            <div class="row">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Expected cash right now</h5></div>
                        <div class="card-body">
                            @include('partials.cash-summary', ['summary' => $summary, 'shop' => $shop])
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Cash movements</h5></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('cash-drawer.movements.store') }}" class="row g-2 mb-3">
                                @csrf
                                <div class="col-md-3">
                                    <select name="type" class="form-select" required>
                                        <option value="in">Cash in</option>
                                        <option value="out">Cash out</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="Amount" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="reason" maxlength="255" class="form-control" placeholder="Reason" required>
                                </div>
                                <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Add</button></div>
                            </form>

                            <table class="table table-sm mb-0">
                                <thead><tr><th>Time</th><th>Type</th><th>Reason</th><th>By</th><th class="text-end">Amount</th></tr></thead>
                                <tbody>
                                @forelse ($movements as $m)
                                    <tr>
                                        <td>{{ $m->moved_at->format('h:i A') }}</td>
                                        <td>{{ $m->type === 'in' ? 'In' : 'Out' }}</td>
                                        <td>{{ $m->reason }}</td>
                                        <td>{{ $m->user?->name }}</td>
                                        <td class="text-end {{ $m->type === 'out' ? 'text-danger' : '' }}">{{ $shop->money($m->amount) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No manual movements yet.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Before you close: checklist</h5>
                            @if ($warnings)<span class="day-status is-open">{{ $warnings }} to check</span>@else<span class="day-status">All done</span>@endif
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach ($checklist as $item)
                            <li class="list-group-item d-flex align-items-start gap-3">
                                <span class="day-status {{ $item['ok'] ? '' : 'is-open' }}">{{ $item['ok'] ? 'Done' : 'Check' }}</span>
                                <div class="flex-fill">
                                    <div class="fw-semibold">{{ $item['label'] }}</div>
                                    <div class="small {{ $item['ok'] ? 'text-muted' : '' }}">{{ $item['detail'] }}</div>
                                </div>
                                @if (! $item['ok'] && $item['url'])
                                <a href="{{ url($item['url']) }}" class="btn btn-sm btn-outline-primary text-nowrap">{{ $item['link'] }}</a>
                                @endif
                            </li>
                            @endforeach
                            <li class="list-group-item small text-muted">Also: count the cash, note any cash in / out, and check today's expenses are entered.</li>
                        </ul>
                    </div>

                    <div class="card border-primary">
                        <div class="card-header"><h5 class="mb-0">Close the day</h5></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('cash-drawer.close') }}"
                                  data-confirm="Close the day? This cannot be undone.">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label">Cash actually counted in the drawer</label>
                                    <input type="number" step="0.01" min="0" name="counted_cash" id="counted" class="form-control" required>
                                    <div class="form-text" id="diff-hint">Expected: {{ $shop->money($summary['expected']) }}</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Note <span class="text-muted">(required if short or over)</span></label>
                                    <textarea name="closing_note" rows="2" maxlength="500" class="form-control">{{ old('closing_note') }}</textarea>
                                </div>
                                @if ($warnings)
                                <input type="hidden" name="checklist_checked" value="0">
                                <label class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" name="checklist_checked" value="1" required>
                                    <span class="form-check-label">I have gone through the checklist ({{ $warnings }} point(s) left open are written in the closing note)</span>
                                </label>
                                @endif
                                <button class="btn btn-danger">Close day</button>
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
                        if (this.value === '') { hint.textContent = 'Expected: ' + expected.toFixed(2); return; }
                        hint.textContent = diff === 0 ? 'Balanced.'
                            : (diff < 0 ? 'Short by ' : 'Over by ') + Math.abs(diff).toFixed(2);
                        hint.className = 'form-text ' + (diff === 0 ? 'text-success' : 'text-danger');
                    });
                })();
            </script>
        @endif
    </div>
</div>
@endsection