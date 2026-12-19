@extends('layouts.app')
@section('title', 'Purchase Order Report')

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
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Purchase Order Report</h4>
            <h6>Orders placed {{ $from }} to {{ $to }}
                @if($filters['supplier_id']) · {{ $suppliers->firstWhere('id', $filters['supplier_id'])?->name }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('purchase-order-report.csv', request()->query()) }}" class="btn btn-outline-secondary">Download Excel (CSV)</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
            @can('purchases.manage')<a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">New order</a>@endcan
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To"></div>
            <div class="col-md-3"><select name="supplier_id" class="form-select" aria-label="Supplier">
                <option value="">All suppliers</option>
                @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected($filters['supplier_id'] === $s->id)>{{ $s->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="status" class="form-select" aria-label="Status">
                <option value="">Every status</option>
                @foreach($statuses as $k => $label)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>@endforeach
                <option value="late" @selected($filters['status'] === 'late')>Late (past expected date)</option>
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $totals['orders'] }}</h3><p>Orders · {{ $totals['open'] }} still open</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="{{ $totals['late'] ? 'rp-bad' : '' }}">{{ $totals['late'] }}</h3><p>Late orders (expected date passed)</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['got']) }}</h3><p>Received of {{ $shop->money($totals['value']) }} ordered</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['pending']) }}</h3><p>Still due from suppliers{{ $totals['fill_rate'] !== null ? ' · ' . $totals['fill_rate'] . '% filled' : '' }}</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <h5 class="mb-2">Orders</h5>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr>
                <th>Order</th><th>Date</th><th>Supplier</th><th>Expected</th><th>Status</th>
                <th class="text-end">Items</th><th class="po-fill">Received</th>
                <th class="text-end">Order value</th><th class="text-end">Received</th><th class="text-end">Still due</th>
            </tr></thead>
            <tbody>
            @forelse($orders as $r)
                <tr>
                    <td><a href="{{ route('purchase-orders.show', $r->order->id) }}">{{ $r->order->order_no }}</a></td>
                    <td>{{ $r->order->ordered_at?->format('d M Y') }}</td>
                    <td>{{ $r->order->supplier?->name ?? '—' }}</td>
                    <td>{{ $r->order->expected_on?->format('d M Y') ?? '—' }}
                        @if($r->late)<div class="po-late">{{ $r->days_late }} {{ $r->days_late === 1 ? 'day' : 'days' }} late</div>@endif</td>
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
                <tr><td colspan="10" class="text-center text-muted py-4">No purchase orders in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div></div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card"><div class="card-body">
                <h5 class="mb-1">Goods still to come</h5>
                <p class="text-muted small mb-2">From the open orders above, the biggest first.</p>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Qty due</th><th class="text-end">Orders</th><th class="text-end">Value</th></tr></thead>
                    <tbody>
                    @forelse($pending as $p)
                        <tr><td>{{ $p->name }}</td><td class="text-end">{{ $qty($p->qty) }}</td><td class="text-end">{{ $p->orders }}</td><td class="text-end">{{ $shop->money($p->value) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">Nothing is waiting: every order has arrived.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">By supplier</h5>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Supplier</th><th class="text-end">Orders</th><th class="text-end">Value</th><th class="text-end">Arrived</th></tr></thead>
                    <tbody>
                    @forelse($bySupplier as $s)
                        <tr><td>{{ $s->name }}</td><td class="text-end">{{ $s->orders }}</td><td class="text-end">{{ $shop->money($s->value) }}</td><td class="text-end">{{ $s->percent }}%</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">No orders.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
    </div>
</div></div>
@endsection
