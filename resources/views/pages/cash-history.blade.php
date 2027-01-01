@extends('layouts.app')
@section('title', __('Day Close History'))
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ __('Day Close History') }}</h4>
                <h6>{{ __('Every closed day with its cash difference') }}</h6>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-3"><div class="card"><div class="card-body">
                <div class="text-muted small">{{ __('Total short') }}</div>
                <h5 class="text-danger mb-0">{{ $shop->money(abs($totals['short'])) }}</h5>
            </div></div></div>
            <div class="col-md-3"><div class="card"><div class="card-body">
                <div class="text-muted small">{{ __('Total over') }}</div>
                <h5 class="text-success mb-0">{{ $shop->money($totals['over']) }}</h5>
            </div></div></div>
        </div>

        <form class="row g-2 mb-3" method="GET">
            <div class="col-auto"><input type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
            <div class="col-auto"><input type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
            <div class="col-auto"><button class="btn btn-primary">{{ __('Filter') }}</button></div>
        </form>

        <div class="card"><div class="card-body table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('Opened') }}</th><th>{{ __('Closed') }}</th><th>{{ __('Cashier') }}</th>
                        <th class="text-end">{{ __('Expected') }}</th><th class="text-end">{{ __('Counted') }}</th>
                        <th class="text-end">{{ __('Difference') }}</th><th>{{ __('Status') }}</th><th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($sessions as $s)
                    <tr>
                        <td>{{ $s->opened_at->translatedFormat('d M Y, h:i A') }}</td>
                        <td>{{ $s->closed_at?->translatedFormat('d M Y, h:i A') ?? '-' }}</td>
                        <td>{{ $s->opener?->name }}</td>
                        <td class="text-end">{{ $s->isOpen() ? '-' : $shop->money($s->expected_cash) }}</td>
                        <td class="text-end">{{ $s->isOpen() ? '-' : $shop->money($s->counted_cash) }}</td>
                        <td class="text-end">
                            @if ($s->isOpen())
                                -
                            @else
                                <span class="{{ $s->adjustedDifference() < 0 ? 'text-danger' : ($s->adjustedDifference() > 0 ? 'text-success' : '') }}">
                                    {{ $shop->money($s->adjustedDifference()) }}
                                </span>
                                @if ($s->adjustments->isNotEmpty())
                                    <small class="d-block text-muted">{{ __('At closing') }}: {{ $shop->money($s->difference) }}</small>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if ($s->isOpen())
                                <span class="badge bg-warning">{{ __('Open') }}</span>
                            @else
                                <span class="badge {{ $s->differenceLabel() === __('Balanced') ? 'bg-success' : 'bg-danger' }}">{{ $s->differenceLabel() }}</span>
                                @if ($s->adjustments->isNotEmpty())
                                    <span class="badge bg-secondary">{{ __('Corrected') }}</span>
                                @endif
                            @endif
                        </td>
                        <td><a href="{{ route('cash-sessions.show', $s) }}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted">{{ __('No days found.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $sessions->links() }}
        </div></div>
    </div>
</div>
@endsection