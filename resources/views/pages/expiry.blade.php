@extends('layouts.app')

@section('title', 'Expiry')

@push('styles')
<style>
	.ex-sub { display: block; color: #6b7280; font-size: 12px; }
	.ex-gone { color: #b42318; font-weight: 700; }
	.ex-soon { color: #b54708; font-weight: 600; }
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty    = fn ($v) => \App\Models\Product::trimNumber($v);
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>Expiry</h4>
				<h6>Expired goods and goods expiring within {{ $days }} days that are still on the shelf</h6>
			</div>
		</div>

		<div class="alert alert-light border small">
			The expiry date is written on each line when the goods are bought (Purchases → New purchase). The stock in hand is taken to be the newest
			purchases, so an old lot drops off this list once that much has been sold. Send a lot back to the supplier, write it off as expired,
			or put it on an offer before it expires.
		</div>

		<div class="card"><div class="card-body">
			<form class="row g-2 align-items-end">
				<div class="col-md-4"><label class="form-label">Expiring within</label>
					<select name="days" class="form-select">@foreach(\App\Http\Controllers\StockAgeController::EXPIRY_DAYS as $d)<option value="{{ $d }}" @selected($days === $d)>{{ $d }} days</option>@endforeach</select></div>
				<div class="col-md-4"><label class="form-label">Category</label>
					<select name="category" class="form-select"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) $category === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
				<div class="col-md-4 d-grid"><button class="btn btn-primary">Show</button></div>
			</form>
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Expired lots on the shelf</div><h3 class="mb-0 ex-gone">{{ $expired->count() }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Value expired (at cost)</div><h3 class="mb-0 ex-gone">{{ $money($expired->sum('value')) }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Expiring in {{ $days }} days</div><h3 class="mb-0 ex-soon">{{ $soon->count() }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Value at risk (at cost)</div><h3 class="mb-0 ex-soon">{{ $money($soon->sum('value')) }}</h3></div></div></div>
		</div>

		@foreach(['Expired — take off the shelf' => $expired, 'Expiring soon' => $soon] as $title => $lots)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ $title }}</h5>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Product</th><th>Expiry</th><th class="text-end">On shelf (est.)</th><th class="text-end">Value</th><th>Bought from</th><th></th></tr></thead>
				<tbody>
				@forelse($lots as $l)
					<tr>
						<td>{{ $l->product->name }}<span class="ex-sub">{{ $l->product->category?->name }} · total stock {{ $qty($l->product->quantity) }}</span></td>
						<td class="text-nowrap {{ $l->days_left < 0 ? 'ex-gone' : ($l->days_left <= 7 ? 'ex-soon' : '') }}">{{ $l->expiry->format('d M Y') }}
							<span class="ex-sub">{{ $l->days_left < 0 ? 'expired ' . abs($l->days_left) . ' day(s) ago' : ($l->days_left === 0 ? 'expires today' : 'in ' . $l->days_left . ' day(s)') }}</span></td>
						<td class="text-end">{{ $qty($l->quantity) }} {{ $l->product->unit?->short_name }}</td>
						<td class="text-end">{{ $money($l->value) }}</td>
						<td>{{ $l->supplier ?? '-' }}<span class="ex-sub"><a href="{{ route('purchases.show', $l->purchase_id) }}">{{ $l->purchase_no }}</a></span></td>
						<td class="text-nowrap text-end">
							@if($canReturn && $l->returnable > 0)
							<a href="{{ route('purchases.show', ['purchase' => $l->purchase_id, 'return_item' => $l->item_id, 'return_qty' => $l->returnable, 'return_reason' => 'expired']) }}" class="btn btn-sm btn-warning">Return to supplier</a>
							@endif
							@if($canWrite)
							<a href="{{ route('stock-adjustment', ['product_id' => $l->product->id, 'quantity' => $qty($l->quantity), 'reason' => 'expired', 'note' => 'Expired ' . $l->expiry->format('d M Y') . ', ' . $l->purchase_no]) }}" class="btn btn-sm btn-outline-danger">Write off</a>
							@endif
							@if($canDiscount && $l->days_left >= 0)
							<a href="{{ route('discounts') }}" class="btn btn-sm btn-outline-secondary">Offer</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="6" class="text-center text-muted py-3">Nothing here.</td></tr>
				@endforelse
				</tbody>
			</table></div>
		</div></div>
		@endforeach
	</div>
</div>
@endsection
