@extends('layouts.app')
@section('title', 'Sales Report')

@push('styles')
@include('partials.report-styles')
@endpush

@section('content')
@php
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y');
    $maxDay = max(1, (float) $byDay->max('total'));
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Sales Report</h4>
            <h6>{{ $from }} to {{ $to }}
                @if($filters['user_id']) · {{ $users->firstWhere('id', $filters['user_id'])?->name }}@endif
                @if($filters['payment_method']) · {{ $methods[$filters['payment_method']] ?? $filters['payment_method'] }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('sales-report.csv', request()->query()) }}" class="btn btn-outline-secondary">Download Excel (CSV)</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To"></div>
            <div class="col-md-3"><select name="user_id" class="form-select" aria-label="Cashier">
                <option value="">All cashiers</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected($filters['user_id'] === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="payment_method" class="form-select" aria-label="Payment">
                <option value="">All payment types</option>
                @foreach ($methods as $k => $label)<option value="{{ $k }}" @selected($filters['payment_method'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['total']) }}</h3><p>Sales ({{ $totals['count'] }} bills)</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['net']) }}</h3><p>Net after returns ({{ $shop->money($totals['returns']) }} back)</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">{{ $shop->money($totals['profit']) }}</h3><p>Profit on these bills{{ $totals['margin'] !== null ? ' · ' . $totals['margin'] . '%' : '' }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['average']) }}</h3><p>Average bill · {{ $qty($totals['qty']) }} items sold</p></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">Summary</h5>
                <table class="table table-sm mb-0"><tbody>
                    <tr><td>Items before discount</td><td class="text-end">{{ $shop->money($totals['subtotal']) }}</td></tr>
                    <tr><td>Discounts given</td><td class="text-end">- {{ $shop->money($totals['discount']) }}</td></tr>
                    <tr><td>Tax on the bills</td><td class="text-end">{{ $shop->money($totals['tax']) }}</td></tr>
                    <tr><th>Sales</th><th class="text-end">{{ $shop->money($totals['total']) }}</th></tr>
                    <tr><td>Money received</td><td class="text-end">{{ $shop->money($totals['received']) }}</td></tr>
                    <tr><td>Given on credit</td><td class="text-end">{{ $shop->money($totals['credit']) }}</td></tr>
                    @if($totals['exchange'] > 0)<tr><td>Paid by exchanged goods</td><td class="text-end">{{ $shop->money($totals['exchange']) }}</td></tr>@endif
                    <tr><td>Returns ({{ $totals['returns_count'] }})</td><td class="text-end">- {{ $shop->money($totals['returns']) }}</td></tr>
                    <tr><th>Net sales</th><th class="text-end">{{ $shop->money($totals['net']) }}</th></tr>
                    <tr><td>Cost of the goods sold</td><td class="text-end">{{ $shop->money($totals['cost']) }}</td></tr>
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">By payment</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse($byMethod as $r)
                    <tr><td>{{ $r->label }} <span class="text-muted">({{ $r->count }})</span></td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
                    @empty<tr><td class="text-muted">No sales.</td></tr>@endforelse
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">By cashier</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse($byCashier as $r)
                    <tr><td>{{ $r->name }} <span class="text-muted">({{ $r->count }} bills)</span></td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
                    @empty<tr><td class="text-muted">No sales.</td></tr>@endforelse
                </tbody></table>
            </div></div>
        </div>

        <div class="col-lg-7">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">Day by day</h5>
                <div class="table-responsive"><table class="table table-sm mb-0">
                    <thead><tr><th>Day</th><th class="text-end">Bills</th><th style="width:35%"></th><th class="text-end">Sales</th><th class="text-end">Profit</th></tr></thead>
                    <tbody>
                    @forelse($byDay as $d)
                    <tr>
                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($d->day)->format('D d M') }}</td>
                        <td class="text-end">{{ $d->count }}</td>
                        <td><div class="rp-bar"><span style="width: {{ round($d->total / $maxDay * 100) }}%"></span></div></td>
                        <td class="text-end">{{ $shop->money($d->total) }}</td>
                        <td class="text-end rp-good">{{ $shop->money($d->profit) }}</td>
                    </tr>
                    @empty<tr><td colspan="5" class="text-center text-muted py-3">No sales in this period.</td></tr>@endforelse
                    </tbody>
                </table></div>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">By category</h5>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end">Qty</th><th class="text-end">Sales</th></tr></thead>
                    <tbody>
                    @forelse($byCategory as $r)
                    <tr><td>{{ $r->name }}</td><td class="text-end">{{ $qty($r->qty) }}</td><td class="text-end">{{ $shop->money($r->amount) }}</td></tr>
                    @foreach($r->subs as $s)
                    <tr class="text-muted"><td class="ps-4">{{ $s->name }}</td><td class="text-end">{{ $qty($s->qty) }}</td><td class="text-end">{{ $shop->money($s->amount) }}</td></tr>
                    @endforeach
                    @empty<tr><td colspan="3" class="text-muted">No sales.</td></tr>@endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
    </div>

    <div class="card"><div class="card-body">
        <h5 class="mb-2">Products sold <small class="text-muted">(best sellers first)</small></h5>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>#</th><th>Product</th><th class="text-end">Qty</th><th class="text-end">Sales</th><th class="text-end">Profit</th></tr></thead>
            <tbody>
            @forelse($byProduct as $i => $r)
            <tr><td>{{ $i + 1 }}</td><td>{{ $r->name }}</td><td class="text-end">{{ $qty($r->qty) }}</td>
                <td class="text-end">{{ $shop->money($r->amount) }}</td><td class="text-end {{ $r->profit < 0 ? 'rp-bad' : 'rp-good' }}">{{ $shop->money($r->profit) }}</td></tr>
            @empty<tr><td colspan="5" class="text-center text-muted py-3">No products sold.</td></tr>@endforelse
            </tbody>
        </table></div>
    </div></div>
</div></div>
@endsection
