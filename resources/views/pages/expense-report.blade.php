@extends('layouts.app')
@section('title', __('Expense Report'))
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Expense Report') }}</h4>
            <h6>{{ __(':filters to :filters2. Total', ['filters' => \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y'), 'filters2' => \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y')]) }}: {{ $shop->money($total) }}</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('expenses.export', array_filter($filters)) }}" class="btn btn-outline-secondary">{{ __('Export CSV') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    <div class="card"><div class="card-body">
        <form class="row g-2 mb-3 d-print-none">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-3"><select name="category" class="form-select">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $c)<option @selected($filters['category'] === $c->name)>{{ $c->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="account_id" class="form-select">
                <option value="">{{ __('All accounts') }}</option>
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($filters['account_id'] == $a->id)>{{ $a->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>

        <table class="table">
            <thead><tr><th>{{ __('Category') }}</th><th class="text-end">{{ __('Expenses') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Share (percent)') }}</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r->category }}</td>
                    <td class="text-end">{{ $r->count }}</td>
                    <td class="text-end">{{ $shop->money($r->total) }}</td>
                    <td class="text-end">{{ $total > 0 ? number_format($r->total / $total * 100, 1) : '0.0' }}%</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center">{{ __('No expenses found.') }}</td></tr>
            @endforelse
            </tbody>
            @if ($rows->isNotEmpty())
            <tfoot><tr class="fw-bold"><td>{{ __('Total') }}</td><td class="text-end">{{ $rows->sum('count') }}</td><td class="text-end">{{ $shop->money($total) }}</td><td class="text-end">100%</td></tr></tfoot>
            @endif
        </table>
        <small class="text-muted">{{ __('An expense counts on the day it was paid. Voided expenses are left out.') }}</small>
    </div></div>
</div></div>
@endsection
