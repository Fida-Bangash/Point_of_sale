@extends('layouts.app')

@section('title', 'Rate History')

@section('content')
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>Rate History</h4>
				<h6>Every change of a purchase or selling rate</h6>
			</div>
			<div class="page-btn"><a href="{{ route('rates') }}" class="btn btn-outline-primary">Back to today's rates</a></div>
		</div>

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('rates.history') }}" class="row g-2 align-items-end">
				<div class="col-sm-3">
					<label class="form-label">From</label>
					<input type="date" name="from" class="form-control" value="{{ $filters['from'] }}">
				</div>
				<div class="col-sm-3">
					<label class="form-label">To</label>
					<input type="date" name="to" class="form-control" value="{{ $filters['to'] }}">
				</div>
				<div class="col-sm-4">
					<label class="form-label">Product</label>
					<input type="text" name="q" class="form-control" value="{{ $filters['q'] }}" placeholder="Product name">
				</div>
				<div class="col-sm-2">
					<button type="submit" class="btn btn-primary w-100">Show</button>
				</div>
			</form>
			@if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
		</div></div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>When</th><th>Product</th><th class="text-end">Purchase rate</th><th class="text-end">Selling rate</th><th>From</th><th>By</th></tr></thead>
				<tbody>
				@forelse($changes as $h)
					@include('partials.rate-change-row', ['h' => $h])
				@empty
					<tr><td colspan="6" class="text-center text-muted">No rate changes in these dates.</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">Red: the rate went up. Green: it went down.</small>
		</div></div>

	</div>
</div>
@endsection
