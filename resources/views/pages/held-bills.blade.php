@extends('layouts.app')
@section('title', 'Held Bills')

@push('styles')
<style>
    .hb-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
    .hb-tabs a { padding: 7px 14px; border: 1px solid var(--pp-line); border-radius: 10px; color: var(--pp-ink); font-size: 13.5px; font-weight: 600; background: #fff; }
    .hb-tabs a:hover { border-color: var(--pp-ink); }
    .hb-tabs a.active { background: var(--pp-ink); border-color: var(--pp-ink); color: #fff; }
    .hb-sub { display: block; color: var(--pp-muted); font-size: 12px; }
    .hb-state { display: inline-block; white-space: nowrap; padding: 3px 10px; border-radius: 8px; font-size: 12px; font-weight: 600; background: var(--pp-line-2); color: var(--pp-ink); }
    .hb-state.held { background: var(--pp-warning-soft); color: #6d3e04; }
    .hb-state.deleted { background: var(--pp-danger-soft); color: #7a1810; }
    .hb-items summary { cursor: pointer; color: var(--pp-ink); font-size: 12.5px; white-space: nowrap; }
    .hb-items ul { margin: 6px 0 0; padding: 0; list-style: none; font-size: 12.5px; min-width: 170px; }
    .hb-items li { display: flex; justify-content: space-between; gap: 14px; padding: 3px 0; border-top: 1px solid var(--pp-line-2); white-space: normal; }
    .hb-items li span:last-child { white-space: nowrap; color: var(--pp-muted); }
</style>
@endpush

@section('content')
@php
    $qty  = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ','), '0'), '.');
    $when = fn ($d) => $d->isToday() ? 'Today, ' . $d->format('h:i A') : $d->format('d M Y, h:i A');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Held Bills</h4>
            <h6>{{ $openCount }} on hold now, {{ $shop->money($openTotal) }} in total</h6>
        </div>
    </div>

    <div class="card"><div class="card-body">
        <nav class="hb-tabs mb-3" aria-label="Held bills">
            @foreach(\App\Models\HeldBillRecord::STATUSES + ['all' => 'All'] as $key => $label)
                <a href="{{ route('held-bills', array_filter(['status' => $key, 'user_id' => $filters['user_id'] ?? null, 'q' => $filters['q'] ?? null])) }}"
                   class="{{ $status === $key ? 'active' : '' }}" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form class="row g-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-3"><select name="user_id" class="form-select" aria-label="Held by">
                <option value="">Everyone</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected((int) ($filters['user_id'] ?? 0) === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
            <div class="col-md-5"><input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search customer or invoice"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Show</button></div>
        </form>
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="card"><div class="card-body">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Held by</th><th>Customer and items</th><th class="text-end">Total</th><th>Held</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($bills as $b)
                    <tr>
                        <td>{{ $b->user_name ?? 'Unknown' }}@if($b->device)<span class="hb-sub">PC {{ $b->device }}</span>@endif</td>
                        <td>{{ $b->customer_name ?: 'Walk-in customer' }}
                            <details class="hb-items">
                                <summary>{{ count($b->lines()) }} {{ Str::plural('item', count($b->lines())) }}</summary>
                                <ul>
                                    @foreach($b->lines() as $line)
                                    <li><span>{{ $line['name'] }}</span><span>{{ $qty($line['quantity']) }} × {{ $shop->money($line['price']) }}</span></li>
                                    @endforeach
                                    @if($b->discount > 0)<li><span>Discount</span><span>- {{ $shop->money($b->discount) }}</span></li>@endif
                                </ul>
                            </details>
                        </td>
                        <td class="text-end text-nowrap">{{ $shop->money($b->total) }}</td>
                        <td class="text-nowrap">{{ $when($b->first_held_at ?? $b->held_at) }}
                            @if($b->times_held > 1)<span class="hb-sub">Held {{ $b->times_held }} times, last {{ $when($b->held_at) }}</span>
                            @elseif($b->state() === 'held')<span class="hb-sub">{{ $b->held_at->diffForHumans() }}</span>@endif
                        </td>
                        <td>
                            <span class="hb-state {{ $b->state() }}">{{ $b->stateLabel() }}</span>
                            @if($b->invoice_no)<span class="hb-sub">{{ $b->invoice_no }}</span>@endif
                            @if($b->closed_by_name)<span class="hb-sub">by {{ $b->closed_by_name }}</span>@endif
                            @if($b->closed_at)<span class="hb-sub">{{ $when($b->closed_at) }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ $status === 'held' ? 'No bill is on hold right now.' : 'No held bills to show here.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $bills->links() }}</div>
        <p class="text-muted small mb-0 mt-2">A held bill is opened and sold on the PC where it was held. Bills of other PCs appear here after a sync.</p>
    </div></div>
</div></div>
@endsection
