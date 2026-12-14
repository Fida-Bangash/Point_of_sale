@extends('layouts.app')
@section('title', 'Expense Report')
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header"><div class="page-title">
        <h4>Expense Report</h4><h6>Total: {{ $shop->money($total) }}</h6>
    </div></div>

    <div class="card"><div class="card-body">
        <form class="row g-2 mb-3">
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
        </form>

        <table class="table">
            <thead><tr><th>Category</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr><td>{{ $r->category }}</td><td class="text-end">{{ $shop->money($r->total) }}</td></tr>
            @empty
                <tr><td colspan="2" class="text-center">No expenses found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection