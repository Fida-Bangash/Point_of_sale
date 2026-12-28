@extends('layouts.app')

@section('title', 'Low Stock')

@push('styles')
<style>
	.ls-sub { display: block; color: #6b7280; font-size: 12px; }
	.ls-badge { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
	.ls-badge.low { background: #fff4e5; color: #b54708; }
	.ls-badge.out { background: #fde8e8; color: #b42318; }
</style>
@endpush

@section('content')
@php
	$out = $products->filter(fn ($p) => (float) $p->quantity <= 0)->count();
@endphp
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>Low Stock</h4>
				<h6>Products at or under their alert quantity: order these</h6>
			</div>
			@if($canBuy)
			<div class="page-btn">
				<a href="{{ route('purchases.create') }}" class="btn btn-added"><i data-feather="plus-circle" class="me-2"></i>New purchase</a>
			</div>
			@endif
		</div>

		@if($products->isEmpty())
		<div class="alert alert-success" data-stay>All products are above their alert quantity. Nothing to order right now.</div>
		@else
		<div class="alert alert-warning">
			<strong>{{ $products->count() }}</strong> {{ $products->count() === 1 ? 'product is' : 'products are' }} low on stock{!! $out ? ', <strong>' . (int) $out . '</strong> of them out of stock' : '' !!}.
		</div>
		@endif

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr>
					<th>Product</th><th>Category</th><th class="text-end">In stock</th><th class="text-end">Alert at</th><th class="text-end">Short by</th>
					<th>Last bought from</th><th></th>
				</tr></thead>
				<tbody>
				@forelse($products as $p)
					@php
						$l     = $last[$p->id] ?? null;
						$short = max((float) $p->alert_quantity - (float) $p->quantity, 0);
						$isOut = (float) $p->quantity <= 0;
					@endphp
					<tr>
						<td>{{ $p->name }}@if($p->sku)<span class="ls-sub">{{ $p->sku }}</span>@endif</td>
						<td>{{ $p->category?->name ?: '-' }}</td>
						<td class="text-end">{{ $p->qty() }} {{ $p->unit?->short_name }} <span class="ls-badge {{ $isOut ? 'out' : 'low' }}">{{ $isOut ? 'Out' : 'Low' }}</span></td>
						<td class="text-end">{{ $p->alertQty() }}</td>
						<td class="text-end">{{ \App\Models\Product::trimNumber($short) }}</td>
						<td>
							@if($l)
								{{ $l->supplier_name ?: '-' }}
								<span class="ls-sub">{{ $shop->money($l->unit_cost) }} on {{ \Illuminate\Support\Carbon::parse($l->purchased_at)->format('d M Y') }}</span>
							@else
								<span class="text-muted">Never bought</span>
							@endif
						</td>
						<td class="text-nowrap">
							@if($canBuy)
							<a href="{{ route('purchases.create', $l ? ['supplier_id' => $l->supplier_id] : []) }}" class="btn btn-sm btn-outline-primary">Buy</a>
							@endif
							@if($canEdit)
							<a href="{{ route('products.edit', $p) }}" class="btn btn-sm btn-outline-secondary" title="Change the alert quantity">Alert level</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="7" class="text-center text-muted">No product is low on stock.</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">Each product's alert quantity is set on its product page. Out-of-stock products are listed first.</small>
		</div></div>

	</div>
</div>
@endsection
