@extends('layouts.app')
@section('title', 'Ledger')

@push('styles')
@include('partials.report-styles')
<style>
    .lg-table th, .lg-table td { white-space: nowrap; }
    .lg-in { color: #067647; }
    .lg-out { color: #b42318; }
</style>
@endpush

@section('content')
@php
    $rows = $ledger['rows'];
    $t    = $ledger['totals'];
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y');
    $money = fn ($v) => $v == 0 ? '-' : $shop->money($v);
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Ledger</h4>
            <h6>{{ \App\Services\ReportService::PERIODS[$period] }} ledger of the whole business · {{ $from }} to {{ $to }}</h6>
        </div>
        <div class="page-btn d-print-none">
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-3">
                <div class="btn-group w-100" role="group">
                    @foreach(\App\Services\ReportService::PERIODS as $k => $label)
                    <input type="radio" class="btn-check" name="period" id="lg-{{ $k }}" value="{{ $k }}" @checked($period === $k) onchange="this.form.submit()">
                    <label class="btn btn-outline-primary" for="lg-{{ $k }}">{{ $label }}</label>
                    @endforeach
                </div>
            </div>
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To"></div>
            <div class="col-md-3 d-grid"><button class="btn btn-primary">Show</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3 class="lg-in">{{ $shop->money($t['money_in']) }}</h3><p>Money in</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="lg-out">{{ $shop->money($t['money_out']) }}</h3><p>Money out</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="{{ $t['net'] < 0 ? 'lg-out' : 'lg-in' }}">{{ $shop->money($t['net']) }}</h3><p>Net (in − out)</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($t['sales']) }}</h3><p>Sales · {{ $shop->money($t['credit_given']) }} on credit</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 lg-table">
                <thead>
                    <tr>
                        <th rowspan="2">{{ $period === 'month' ? 'Month' : ($period === 'week' ? 'Week' : 'Day') }}</th>
                        <th colspan="3" class="text-center border-start">Business</th>
                        <th colspan="3" class="text-center border-start lg-in">Money in</th>
                        <th colspan="3" class="text-center border-start lg-out">Money out</th>
                        <th rowspan="2" class="text-end border-start">Net</th>
                    </tr>
                    <tr>
                        <th class="text-end border-start">Sales</th><th class="text-end">Credit given</th><th class="text-end">Purchases</th>
                        <th class="text-end border-start">From sales</th><th class="text-end">Payments received</th><th class="text-end">Supplier refunds</th>
                        <th class="text-end border-start">Refunds</th><th class="text-end">Supplier paid</th><th class="text-end">Expenses</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td><a href="{{ route('sales-report', ['from' => $r['from'], 'to' => $r['to']]) }}" title="Sales of this period">{{ $r['label'] }}</a></td>
                        <td class="text-end border-start">{{ $money($r['sales']) }}</td>
                        <td class="text-end">{{ $money($r['credit_given']) }}</td>
                        <td class="text-end">{{ $money($r['purchases']) }}</td>
                        <td class="text-end border-start">{{ $money($r['sales_received']) }}</td>
                        <td class="text-end">{{ $money($r['collected']) }}</td>
                        <td class="text-end">{{ $money($r['supplier_refunds']) }}</td>
                        <td class="text-end border-start">{{ $money($r['refunds_paid']) }}</td>
                        <td class="text-end">{{ $money($r['supplier_paid']) }}</td>
                        <td class="text-end">{{ $money($r['expenses']) }}</td>
                        <td class="text-end border-start fw-bold {{ $r['net'] < 0 ? 'lg-out' : 'lg-in' }}">{{ $shop->money($r['net']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted py-4">Nothing happened in this period.</td></tr>
                @endforelse
                </tbody>
                @if($rows->isNotEmpty())
                <tfoot>
                    <tr class="fw-bold">
                        <td>Total</td>
                        <td class="text-end border-start">{{ $shop->money($t['sales']) }}</td>
                        <td class="text-end">{{ $shop->money($t['credit_given']) }}</td>
                        <td class="text-end">{{ $shop->money($t['purchases']) }}</td>
                        <td class="text-end border-start">{{ $shop->money($t['sales_received']) }}</td>
                        <td class="text-end">{{ $shop->money($t['collected']) }}</td>
                        <td class="text-end">{{ $shop->money($t['supplier_refunds']) }}</td>
                        <td class="text-end border-start">{{ $shop->money($t['refunds_paid']) }}</td>
                        <td class="text-end">{{ $shop->money($t['supplier_paid']) }}</td>
                        <td class="text-end">{{ $shop->money($t['expenses']) }}</td>
                        <td class="text-end border-start {{ $t['net'] < 0 ? 'lg-out' : 'lg-in' }}">{{ $shop->money($t['net']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        <p class="text-muted small mt-2 mb-0">
            <b>Money in</b> = money received for sales (cash, card, wallets, bank) + customer payments + money suppliers gave back.
            <b>Money out</b> = refunds paid to customers + payments to suppliers + expenses.
            Credit sales and credit purchases are shown, but are not money in or out until they are paid.
        </p>
    </div></div>
</div></div>
@endsection
