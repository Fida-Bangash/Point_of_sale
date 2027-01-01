@extends('layouts.app')
@section('title', __('Purchase Order Report'))

@push('styles')
@include('partials.report-styles')
<style>
    .po-late { color: #b42318; font-weight: 600; font-size: 12px; }
    .po-fill { min-width: 110px; }
</style>
@endpush

@section('content')
@php
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Purchase Order Report') }}</h4>
            <h6>{{ __('Orders placed :from to :to', ['from' => $from, 'to' => $to]) }}
                @if($filters['supplier_id']) · {{ $suppliers->firstWhere('id', $filters['supplier_id'])?->name }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('purchase-order-report.csv', request()->query()) }}" class="btn btn-outline-secondary">{{ __('Download Excel (CSV)') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
            @can('purchases.manage')<a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">{{ __('New order') }}</a>@endcan
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-3"><select name="supplier_id" class="form-select" aria-label="{{ __('Supplier') }}">
                <option value="">{{ __('All suppliers') }}</option>
                @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected($filters['supplier_id'] === $s->id)>{{ $s->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="status" class="form-select" aria-label="{{ __('Status') }}">
                <option value="">{{ __('Every status') }}</option>
                @foreach($statuses as $k => $label)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>@endforeach
                <option value="late" @selected($filters['status'] === 'late')>{{ __('Late (past expected date)') }}</option>
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $totals['orders'] }}</h3><p>{{ __('Orders · :totals still open', ['totals' => $totals['open']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="{{ $totals['late'] ? 'rp-bad' : '' }}">{{ $totals['late'] }}</h3><p>{{ __('Late orders (expected date passed)') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['got']) }}</h3><p>{{ __('Received of :totals ordered', ['totals' => $shop->money($totals['value'])]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['pending']) }}</h3><p>{{ __('Still due from suppliers') . ($totals['fill_rate'] !== null ? ' · ' . __(':totals% filled', ['totals' => $totals['fill_rate']]) : '') }}</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <h5 class="mb-2">{{ __('Orders') }}</h5>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr>
                <th>{{ __('Order') }}</th><th>{{ __('Date') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Expected') }}</th><th>{{ __('Status') }}</th>
                <th class="text-end">{{ __('Items') }}</th><th class="po-fill">{{ __('Received') }}</th>
                <th class="text-end">{{ __('Order value') }}</th><th class="text-end">{{ __('Received') }}</th><th class="text-end">{{ __('Still due') }}</th>
            </tr></thead>
            <tbody>
            @forelse($orders as $r)
                <tr>
                    <td><a href="{{ route('purchase-orders.show', $r->order->id) }}">{{ $r->order->order_no }}</a></td>
                    <td>{{ $r->order->ordered_at?->translatedFormat('d M Y') }}</td>
                    <td>{{ $r->order->supplier?->name ?? '—' }}</td>
                    <td>{{ $r->order->expected_on?->translatedFormat('d M Y') ?? '—' }}
                        @if($r->late)<div class="po-late">{{ $r->days_late === 1 ? __(':days_late day late', ['days_late' => $r->days_late]) : __(':days_late days late', ['days_late' => $r->days_late]) }}</div>@endif</td>
                    <td><span class="badge {{ $r->order->statusClass() }}">{{ $r->order->statusLabel() }}</span></td>
                    <td class="text-end">{{ $r->lines }}</td>
                    <td class="po-fill">
                        <span class="small">{{ $qty($r->received) }} / {{ $qty($r->ordered) }} · {{ $r->percent }}%</span>
                        <div class="rp-bar"><span style="width: {{ $r->percent }}%"></span></div>
                    </td>
                    <td class="text-end">{{ $shop->money($r->value) }}</td>
                    <td class="text-end">{{ $shop->money($r->got) }}</td>
                    <td class="text-end">{{ $r->pending > 0 ? $shop->money($r->pending) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-4">{{ __('No purchase orders in this period.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div></div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card"><div class="card-body">
                <h5 class="mb-1">{{ __('Goods still to come') }}</h5>
                <p class="text-muted small mb-2">{{ __('From the open orders above, the biggest first.') }}</p>
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Product') }}</th><th class="text-end">{{ __('Qty due') }}</th><th class="text-end">{{ __('Orders') }}</th><th class="text-end">{{ __('Value') }}</th></tr></thead>
                    <tbody>
                    @forelse($pending as $p)
                        <tr><td>{{ $p->name }}</td><td class="text-end">{{ $qty($p->qty) }}</td><td class="text-end">{{ $p->orders }}</td><td class="text-end">{{ $shop->money($p->value) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">{{ __('Nothing is waiting: every order has arrived.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By supplier') }}</h5>
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Orders') }}</th><th class="text-end">{{ __('Value') }}</th><th class="text-end">{{ __('Arrived') }}</th></tr></thead>
                    <tbody>
                    @forelse($bySupplier as $s)
                        <tr><td>{{ $s->name }}</td><td class="text-end">{{ $s->orders }}</td><td class="text-end">{{ $shop->money($s->value) }}</td><td class="text-end">{{ $s->percent }}%</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">{{ __('No orders.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
    </div>
</div></div>
@endsection
