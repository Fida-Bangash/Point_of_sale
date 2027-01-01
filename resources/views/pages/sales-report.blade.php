@extends('layouts.app')
@section('title', __('Sales Report'))

@push('styles')
@include('partials.report-styles')
@endpush

@section('content')
@php
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    $maxDay = max(1, (float) $byDay->max('total'));
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Sales Report') }}</h4>
            <h6>{{ __(':from to :to', ['from' => $from, 'to' => $to]) }}
                @if($filters['user_id']) · {{ $users->firstWhere('id', $filters['user_id'])?->name }}@endif
                @if($filters['payment_method']) · {{ $methods[$filters['payment_method']] ?? $filters['payment_method'] }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('sales-report.csv', request()->query()) }}" class="btn btn-outline-secondary">{{ __('Download Excel (CSV)') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-3"><select name="user_id" class="form-select" aria-label="{{ __('Cashier') }}">
                <option value="">{{ __('All cashiers') }}</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected($filters['user_id'] === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="payment_method" class="form-select" aria-label="{{ __('Payment') }}">
                <option value="">{{ __('All payment types') }}</option>
                @foreach ($methods as $k => $label)<option value="{{ $k }}" @selected($filters['payment_method'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['total']) }}</h3><p>{{ __('Sales (:totals bills)', ['totals' => $totals['count']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['net']) }}</h3><p>{{ __('Net after returns (:totals back)', ['totals' => $shop->money($totals['returns'])]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">{{ $shop->money($totals['profit']) }}</h3><p>{{ __('Profit on these bills') . ($totals['margin'] !== null ? ' · ' . $totals['margin'] . '%' : '') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['average']) }}</h3><p>{{ __('Average bill · :totals items sold', ['totals' => $qty($totals['qty'])]) }}</p></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Summary') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    <tr><td>{{ __('Items before discount') }}</td><td class="text-end">{{ $shop->money($totals['subtotal']) }}</td></tr>
                    <tr><td>{{ __('Discounts given') }}</td><td class="text-end">- {{ $shop->money($totals['discount']) }}</td></tr>
                    <tr><td>{{ __('Tax on the bills') }}</td><td class="text-end">{{ $shop->money($totals['tax']) }}</td></tr>
                    <tr><th>{{ __('Sales') }}</th><th class="text-end">{{ $shop->money($totals['total']) }}</th></tr>
                    <tr><td>{{ __('Money received') }}</td><td class="text-end">{{ $shop->money($totals['received']) }}</td></tr>
                    <tr><td>{{ __('Given on credit') }}</td><td class="text-end">{{ $shop->money($totals['credit']) }}</td></tr>
                    @if($totals['exchange'] > 0)<tr><td>{{ __('Paid by exchanged goods') }}</td><td class="text-end">{{ $shop->money($totals['exchange']) }}</td></tr>@endif
                    <tr><td>{{ __('Returns (:totals)', ['totals' => $totals['returns_count']]) }}</td><td class="text-end">- {{ $shop->money($totals['returns']) }}</td></tr>
                    <tr><th>{{ __('Net sales') }}</th><th class="text-end">{{ $shop->money($totals['net']) }}</th></tr>
                    <tr><td>{{ __('Cost of the goods sold') }}</td><td class="text-end">{{ $shop->money($totals['cost']) }}</td></tr>
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By payment') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse($byMethod as $r)
                    <tr><td>{{ $r->label }} <span class="text-muted">({{ $r->count }})</span></td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
                    @empty<tr><td class="text-muted">{{ __('No sales.') }}</td></tr>@endforelse
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By cashier') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse($byCashier as $r)
                    <tr><td>{{ $r->name }} <span class="text-muted">{{ __('(:count bills)', ['count' => $r->count]) }}</span></td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
                    @empty<tr><td class="text-muted">{{ __('No sales.') }}</td></tr>@endforelse
                </tbody></table>
            </div></div>
        </div>

        <div class="col-lg-7">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Day by day') }}</h5>
                <div class="table-responsive"><table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Day') }}</th><th class="text-end">{{ __('Bills') }}</th><th style="width:35%"></th><th class="text-end">{{ __('Sales') }}</th><th class="text-end">{{ __('Profit') }}</th></tr></thead>
                    <tbody>
                    @forelse($byDay as $d)
                    <tr>
                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($d->day)->translatedFormat('D d M') }}</td>
                        <td class="text-end">{{ $d->count }}</td>
                        <td><div class="rp-bar"><span style="width: {{ round($d->total / $maxDay * 100) }}%"></span></div></td>
                        <td class="text-end">{{ $shop->money($d->total) }}</td>
                        <td class="text-end rp-good">{{ $shop->money($d->profit) }}</td>
                    </tr>
                    @empty<tr><td colspan="5" class="text-center text-muted py-3">{{ __('No sales in this period.') }}</td></tr>@endforelse
                    </tbody>
                </table></div>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By category') }}</h5>
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Category') }}</th><th class="text-end">{{ __('Qty') }}</th><th class="text-end">{{ __('Sales') }}</th></tr></thead>
                    <tbody>
                    @forelse($byCategory as $r)
                    <tr><td>{{ $r->name }}</td><td class="text-end">{{ $qty($r->qty) }}</td><td class="text-end">{{ $shop->money($r->amount) }}</td></tr>
                    @foreach($r->subs as $s)
                    <tr class="text-muted"><td class="ps-4">{{ $s->name }}</td><td class="text-end">{{ $qty($s->qty) }}</td><td class="text-end">{{ $shop->money($s->amount) }}</td></tr>
                    @endforeach
                    @empty<tr><td colspan="3" class="text-muted">{{ __('No sales.') }}</td></tr>@endforelse
                    </tbody>
                </table>
            </div></div>
        </div>
    </div>

    <div class="card"><div class="card-body">
        <h5 class="mb-2">{{ __('Products sold') }} <small class="text-muted">{{ __('(best sellers first)') }}</small></h5>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>#</th><th>{{ __('Product') }}</th><th class="text-end">{{ __('Qty') }}</th><th class="text-end">{{ __('Sales') }}</th><th class="text-end">{{ __('Profit') }}</th></tr></thead>
            <tbody>
            @forelse($byProduct as $i => $r)
            <tr><td>{{ $i + 1 }}</td><td>{{ $r->name }}</td><td class="text-end">{{ $qty($r->qty) }}</td>
                <td class="text-end">{{ $shop->money($r->amount) }}</td><td class="text-end {{ $r->profit < 0 ? 'rp-bad' : 'rp-good' }}">{{ $shop->money($r->profit) }}</td></tr>
            @empty<tr><td colspan="5" class="text-center text-muted py-3">{{ __('No products sold.') }}</td></tr>@endforelse
            </tbody>
        </table></div>
    </div></div>
</div></div>
@endsection
