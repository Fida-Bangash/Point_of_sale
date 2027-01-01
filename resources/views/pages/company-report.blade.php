@extends('layouts.app')
@section('title', __('Company Report'))

@push('styles')
@include('partials.report-styles')
<style>
    .cr-h { font-size: 13px; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; margin: 0 0 8px; }
    .cr-big { font-size: 26px; font-weight: 700; }
</style>
@endpush

@section('content')
@php
    $s = $r['sales'];
    $pl = $r['pl'];
    $p = $r['purchases'];
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    $maxDay = max(1, (float) $r['byDay']->max('total'));
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Company Report') }}</h4>
            <h6>{{ $shop->shop_name }} · {{ __('the whole business at a glance · :from to :to', ['from' => $from, 'to' => $to]) }}</h6>
        </div>
        <div class="page-btn d-print-none">
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-4"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-4"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-4 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    {{-- 1. The result --}}
    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Net sales') }}</p><div class="cr-big">{{ $shop->money($pl['net_sales']) }}</div><p>{{ __(':value bills · average :amount', ['value' => $s['count'], 'amount' => $shop->money($s['average'])]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Gross profit') }}</p><div class="cr-big rp-good">{{ $shop->money($pl['gross_profit']) }}</div><p>{{ __('after the cost of goods') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Expenses') }}</p><div class="cr-big rp-bad">{{ $shop->money($pl['expenses']) }}</div><p>{{ __('rent, bills, salaries …') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Net profit') }}</p><div class="cr-big {{ $pl['net_profit'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $shop->money($pl['net_profit']) }}</div><p>{{ $pl['margin'] !== null ? __(':pl% of net sales', ['pl' => $pl['margin']]) : '' }}</p></div></div>
    </div>

    {{-- 2. Where the business stands today --}}
    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Money in accounts') }}</p><div class="cr-big">{{ $shop->money($r['cash_total']) }}</div>
            <p>@foreach($r['accounts'] as $a){{ $a['account']->name }} {{ $shop->money($a['balance']) }}@if(! $loop->last) · @endif @endforeach</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Customers owe you') }}</p><div class="cr-big">{{ $shop->money($r['receivable']) }}</div><p>{{ __(':value customers on credit', ['value' => $r['debtors']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('You owe suppliers') }}</p><div class="cr-big">{{ $shop->money($r['payable']) }}</div><p>{{ __('supplier accounts') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><p class="cr-h">{{ __('Stock value') }}</p><div class="cr-big">{{ $shop->money($r['stock']['cost']) }}</div>
            <p>{{ __('at cost · :amount at sale price · :value low, :value2 out', ['amount' => $shop->money($r['stock']['retail']), 'value' => $r['stock']['low'], 'value2' => $r['stock']['out']]) }}</p></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Profit & loss') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    <tr><td>{{ __('Sales (after discount)') }}</td><td class="text-end">{{ $shop->money($pl['sales']) }}</td></tr>
                    <tr><td>{{ __('Less: returns') }}</td><td class="text-end">- {{ $shop->money($pl['returns']) }}</td></tr>
                    @if($pl['tax'] != 0)<tr><td>{{ __('Less: tax collected') }}</td><td class="text-end">- {{ $shop->money($pl['tax']) }}</td></tr>@endif
                    <tr class="fw-bold"><td>{{ __('Net sales') }}</td><td class="text-end">{{ $shop->money($pl['net_sales']) }}</td></tr>
                    <tr><td>{{ __('Less: cost of goods sold') }}</td><td class="text-end">- {{ $shop->money($pl['cost_of_goods']) }}</td></tr>
                    <tr class="fw-bold"><td>{{ __('Gross profit') }}</td><td class="text-end">{{ $shop->money($pl['gross_profit']) }}</td></tr>
                    <tr><td>{{ __('Less: expenses') }}</td><td class="text-end">- {{ $shop->money($pl['expenses']) }}</td></tr>
                    <tr class="fw-bold"><td>{{ __('Net profit') }}</td><td class="text-end {{ $pl['net_profit'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $shop->money($pl['net_profit']) }}</td></tr>
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Money in and out') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    <tr><td>{{ __('Received for sales') }}</td><td class="text-end rp-good">{{ $shop->money($r['ledger']['sales_received']) }}</td></tr>
                    <tr><td>{{ __('Customer payments') }}</td><td class="text-end rp-good">{{ $shop->money($r['ledger']['collected']) }}</td></tr>
                    <tr><td>{{ __('Paid to suppliers') }}</td><td class="text-end rp-bad">{{ $shop->money($r['ledger']['supplier_paid']) }}</td></tr>
                    <tr><td>{{ __('Expenses') }}</td><td class="text-end rp-bad">{{ $shop->money($r['ledger']['expenses']) }}</td></tr>
                    <tr><td>{{ __('Refunds to customers') }}</td><td class="text-end rp-bad">{{ $shop->money($r['ledger']['refunds_paid']) }}</td></tr>
                    <tr class="fw-bold"><td>{{ __('Net money flow') }}</td><td class="text-end {{ $r['ledger']['net'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $shop->money($r['ledger']['net']) }}</td></tr>
                    <tr><td class="text-muted">{{ __('Credit given on sales') }}</td><td class="text-end text-muted">{{ $shop->money($r['ledger']['credit_given']) }}</td></tr>
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Purchases') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                    <tr><td>{{ __('Bought (:value purchases)', ['value' => $p['count']]) }}</td><td class="text-end">{{ $shop->money($p['total']) }}</td></tr>
                    <tr><td>{{ __('Returned to suppliers') }}</td><td class="text-end">- {{ $shop->money($p['returned']) }}</td></tr>
                    <tr class="fw-bold"><td>{{ __('Net purchases') }}</td><td class="text-end">{{ $shop->money($p['net']) }}</td></tr>
                    <tr><td>{{ __('Bought on credit') }}</td><td class="text-end">{{ $shop->money($p['on_credit']) }}</td></tr>
                </tbody></table>
            </div></div>
        </div>

        <div class="col-lg-6">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Sales day by day') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                @forelse($r['byDay'] as $d)
                    <tr><td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($d->day)->translatedFormat('D d M') }}</td>
                        <td style="width:45%"><div class="rp-bar"><span style="width: {{ round($d->total / $maxDay * 100) }}%"></span></div></td>
                        <td class="text-end">{{ $shop->money($d->total) }}</td></tr>
                @empty<tr><td class="text-muted">{{ __('No sales in this period.') }}</td></tr>@endforelse
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Top 5 products') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                @forelse($r['topProducts'] as $i => $t)
                    <tr><td>{{ $i + 1 }}. {{ $t->name }}</td><td class="text-end text-muted">{{ $qty($t->qty) }}</td><td class="text-end">{{ $shop->money($t->amount) }}</td></tr>
                @empty<tr><td class="text-muted">{{ __('No sales.') }}</td></tr>@endforelse
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('Top 5 customers') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                @forelse($r['topCustomers'] as $i => $c)
                    <tr><td>{{ $i + 1 }}. {{ $c->name }}</td><td class="text-end text-muted">{{ __(':value bills', ['value' => $c->n]) }}</td><td class="text-end">{{ $shop->money($c->total) }}</td></tr>
                @empty<tr><td class="text-muted">{{ __('No registered customers bought in this period.') }}</td></tr>@endforelse
                </tbody></table>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By payment and cashier') }}</h5>
                <table class="table table-sm mb-0"><tbody>
                @foreach($r['byMethod'] as $m)
                    <tr><td>{{ $m->label }}</td><td class="text-end text-muted">{{ $m->count }}</td><td class="text-end">{{ $shop->money($m->total) }}</td></tr>
                @endforeach
                @foreach($r['byCashier'] as $c)
                    <tr><td>{{ __('Cashier') }}: {{ $c->name }}</td><td class="text-end text-muted">{{ $c->count }}</td><td class="text-end">{{ $shop->money($c->total) }}</td></tr>
                @endforeach
                </tbody></table>
            </div></div>
        </div>
    </div>
</div></div>
@endsection
