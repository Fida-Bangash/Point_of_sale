@extends('layouts.app')
@section('title', __('Profit & Loss'))
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Profit & Loss') }}</h4>
            <h6>{{ __(':pl to :pl2', ['pl' => \Illuminate\Support\Carbon::parse($pl['from'])->translatedFormat('d M Y'), 'pl2' => \Illuminate\Support\Carbon::parse($pl['to'])->translatedFormat('d M Y')]) }}</h6>
        </div>
        <div class="page-btn d-print-none">
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card"><div class="card-body">
        <form class="row g-2 mb-3 d-print-none">
            <div class="col-md-3"><input type="date" name="from" value="{{ $pl['from'] }}" class="form-control"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $pl['to'] }}" class="form-control"></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>

        <div class="table-responsive"><table class="table">
            <tbody>
                <tr><td>{{ __('Sales (:pl invoices, after discount)', ['pl' => $pl['invoices']]) }}</td><td class="text-end">{{ $shop->money($pl['sales']) }}</td></tr>
                <tr><td>{{ __('Less: returns') }}</td><td class="text-end">- {{ $shop->money($pl['returns']) }}</td></tr>
                @if ($pl['tax'] != 0)
                <tr><td>{{ __('Less: tax collected') }} <small class="text-muted">{{ __('(not the shop\'s income)') }}</small></td><td class="text-end">- {{ $shop->money($pl['tax']) }}</td></tr>
                @endif
                <tr class="fw-bold"><td>{{ __('Net sales') }}</td><td class="text-end">{{ $shop->money($pl['net_sales']) }}</td></tr>
                <tr><td>{{ __('Less: cost of goods sold') }}</td><td class="text-end">- {{ $shop->money($pl['cost_of_goods']) }}</td></tr>
                <tr class="fw-bold table-light"><td>{{ __('Gross profit') }}</td><td class="text-end">{{ $shop->money($pl['gross_profit']) }}</td></tr>
                <tr><td colspan="2" class="pt-3"><strong>{{ __('Expenses') }}</strong>
                    @can('expenses.view') <a href="{{ route('expense-list', ['from' => $pl['from'], 'to' => $pl['to']]) }}" class="small ms-2 d-print-none">{{ __('see list') }}</a>@endcan
                </td></tr>
                @forelse ($pl['by_category'] as $r)
                    <tr><td class="ps-4">{{ $r->category }}</td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
                @empty
                    <tr><td class="ps-4 text-muted">{{ __('No expenses') }}</td><td class="text-end">{{ $shop->money(0) }}</td></tr>
                @endforelse
                <tr class="fw-bold"><td>{{ __('Total expenses') }}</td><td class="text-end">- {{ $shop->money($pl['expenses']) }}</td></tr>
                <tr @class(['fw-bold', 'table-success' => $pl['net_profit'] >= 0, 'table-danger' => $pl['net_profit'] < 0])>
                    <td>{{ $pl['net_profit'] >= 0 ? __('Net profit') : __('Net loss') }}</td>
                    <td class="text-end">{{ $shop->money($pl['net_profit']) }}@if ($pl['margin'] !== null) <span class="text-muted small">{{ __('(:pl% of net sales)', ['pl' => $pl['margin']]) }}</span>@endif</td>
                </tr>
            </tbody>
        </table></div>
        <small class="text-muted">{{ __('Cost of goods uses the purchase price saved on each sale. Returned goods put back on the shelf reduce it; goods not restocked stay a loss. Voided expenses are left out.') }}</small>
    </div></div>
</div></div>
@endsection
