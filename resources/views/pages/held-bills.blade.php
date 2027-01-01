@extends('layouts.app')
@section('title', __('Held Bills'))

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
    $when = fn ($d) => $d->isToday() ? __('Today, :value', ['value' => $d->format('h:i A')]) : $d->translatedFormat('d M Y, h:i A');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Held Bills') }}</h4>
            <h6>{{ __(':open_count on hold now, :open_total in total', ['open_count' => $openCount, 'open_total' => $shop->money($openTotal)]) }}</h6>
        </div>
    </div>

    <div class="card"><div class="card-body">
        <nav class="hb-tabs mb-3" aria-label="{{ __('Held bills') }}">
            @foreach(array_map('__', \App\Models\HeldBillRecord::STATUSES) + ['all' => __('All')] as $key => $label)
                <a href="{{ route('held-bills', array_filter(['status' => $key, 'user_id' => $filters['user_id'] ?? null, 'q' => $filters['q'] ?? null])) }}"
                   class="{{ $status === $key ? 'active' : '' }}" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form class="row g-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-3"><select name="user_id" class="form-select" aria-label="{{ __('Held by') }}">
                <option value="">{{ __('Everyone') }}</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected((int) ($filters['user_id'] ?? 0) === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
            <div class="col-md-5"><input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Search customer or invoice') }}"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('Show') }}</button></div>
        </form>
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="card"><div class="card-body">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>{{ __('Held by') }}</th><th>{{ __('Customer and items') }}</th><th class="text-end">{{ __('Total') }}</th><th>{{ __('Held') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @forelse($bills as $b)
                    <tr>
                        <td>{{ $b->user_name ?? __('Unknown') }}@if($b->device)<span class="hb-sub">{{ __('PC :device', ['device' => $b->device]) }}</span>@endif</td>
                        <td>{{ $b->customer_name ?: __('Walk-in customer') }}
                            <details class="hb-items">
                                <summary>{{ count($b->lines()) }} {{ Str::plural('item', count($b->lines())) }}</summary>
                                <ul>
                                    @foreach($b->lines() as $line)
                                    <li><span>{{ $line['name'] }}</span><span>{{ $qty($line['quantity']) }} × {{ $shop->money($line['price']) }}</span></li>
                                    @endforeach
                                    @if($b->discount > 0)<li><span>{{ __('Discount') }}</span><span>- {{ $shop->money($b->discount) }}</span></li>@endif
                                </ul>
                            </details>
                        </td>
                        <td class="text-end text-nowrap">{{ $shop->money($b->total) }}</td>
                        <td class="text-nowrap">{{ $when($b->first_held_at ?? $b->held_at) }}
                            @if($b->times_held > 1)<span class="hb-sub">{{ __('Held :times_held times, last :held_at', ['times_held' => $b->times_held, 'held_at' => $when($b->held_at)]) }}</span>
                            @elseif($b->state() === 'held')<span class="hb-sub">{{ $b->held_at->diffForHumans() }}</span>@endif
                        </td>
                        <td>
                            <span class="hb-state {{ $b->state() }}">{{ $b->stateLabel() }}</span>
                            @if($b->invoice_no)<span class="hb-sub">{{ $b->invoice_no }}</span>@endif
                            @if($b->closed_by_name)<span class="hb-sub">{{ __('by :closed_by_name', ['closed_by_name' => $b->closed_by_name]) }}</span>@endif
                            @if($b->closed_at)<span class="hb-sub">{{ $when($b->closed_at) }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ $status === 'held' ? __('No bill is on hold right now.') : __('No held bills to show here.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $bills->links() }}</div>
        <p class="text-muted small mb-0 mt-2">{{ __('A held bill is opened and sold on the PC where it was held. Bills of other PCs appear here after a sync.') }}</p>
    </div></div>
</div></div>
@endsection
