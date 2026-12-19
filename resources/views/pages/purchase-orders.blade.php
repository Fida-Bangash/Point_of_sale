@extends('layouts.app')

@section('title', 'Purchase Orders')

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$tabs   = ['waiting' => 'Waiting', \App\Models\PurchaseOrder::RECEIVED => 'Received', \App\Models\PurchaseOrder::CANCELLED => 'Cancelled', 'all' => 'All'];
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>Purchase Orders</h4>
				<h6>Goods asked from suppliers. Stock goes up only when the goods arrive ("Receive goods").</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('reorder') }}" class="btn btn-outline-secondary">What to order</a>
				@if($canManage)
				<a href="{{ route('purchase-orders.create') }}" class="btn btn-added"><i data-feather="plus-circle" class="me-2"></i>New order</a>
				@endif
			</div>
		</div>

		@if($canManage && $pending > 0)
		<div class="alert alert-warning d-flex justify-content-between align-items-center">
			<span>Staff have asked for goods: <b>{{ $pending }}</b> request(s) are waiting.</span>
			<a href="{{ route('purchase-requests') }}" class="btn btn-sm btn-warning">See requests</a>
		</div>
		@endif

		<div class="card"><div class="card-body">
			<form method="GET" class="row g-2 align-items-center">
				<div class="col-md-6">
					<div class="btn-group" role="group">
						@foreach($tabs as $k => $label)
						<a href="{{ route('purchase-orders', array_filter(['status' => $k, 'supplier_id' => $filters['supplier_id'] ?? null])) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
						@endforeach
					</div>
				</div>
				<div class="col-md-4">
					<input type="hidden" name="status" value="{{ $status }}">
					<select name="supplier_id" class="form-select" onchange="this.form.submit()" aria-label="Supplier">
						<option value="">All suppliers</option>
						@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) ($filters['supplier_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach
					</select>
				</div>
			</form>
		</div></div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Ordered</th><th>Order</th><th>Supplier</th><th class="text-end">Items</th><th class="text-end">Estimate</th><th>Expected</th><th>Status</th><th>By</th><th></th></tr></thead>
				<tbody>
				@forelse($orders as $o)
					<tr>
						<td>{{ $o->ordered_at->format('d M Y') }}</td>
						<td>{{ $o->order_no }}</td>
						<td>{{ $o->supplier?->name ?: '-' }}</td>
						<td class="text-end">{{ $o->items_count }}</td>
						<td class="text-end">{{ $money($o->total) }}</td>
						<td>{{ $o->expected_on?->format('d M Y') ?: '-' }}@if($o->isLate())<small class="d-block text-danger">Late</small>@endif</td>
						<td><span class="badge {{ $o->statusClass() }}">{{ $o->statusLabel() }}</span></td>
						<td>{{ $o->user?->name ?: '-' }}</td>
						<td class="text-nowrap">
							<a href="{{ route('purchase-orders.show', $o) }}" class="btn btn-sm btn-outline-primary">Open</a>
							@if($canManage && $o->isOpen())
							<a href="{{ route('purchases.create', ['order' => $o->id]) }}" class="btn btn-sm btn-success">Receive goods</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="9" class="text-center text-muted py-4">No orders here.</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<div class="mt-2">{{ $orders->links() }}</div>
		</div></div>
	</div>
</div>
@endsection
