@extends('layouts.app')

@section('title', __('Purchase Orders'))

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$tabs   = ['waiting' => __('Waiting'), \App\Models\PurchaseOrder::RECEIVED => __('Received'), \App\Models\PurchaseOrder::CANCELLED => __('Cancelled'), 'all' => __('All')];
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Purchase Orders') }}</h4>
				<h6>{{ __('Goods asked from suppliers. Stock goes up only when the goods arrive ("Receive goods").') }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('reorder') }}" class="btn btn-outline-secondary">{{ __('What to order') }}</a>
				@if($canManage)
				<a href="{{ route('purchase-orders.create') }}" class="btn btn-added"><i data-feather="plus-circle" class="me-2"></i>{{ __('New order') }}</a>
				@endif
			</div>
		</div>

		@if($canManage && $pending > 0)
		<div class="alert alert-warning d-flex justify-content-between align-items-center">
			<span>{!! __('Staff have asked for goods: <b>:pending</b> request(s) are waiting.', ['pending' => e($pending)]) !!}</span>
			<a href="{{ route('purchase-requests') }}" class="btn btn-sm btn-warning">{{ __('See requests') }}</a>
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
					<select name="supplier_id" class="form-select" onchange="this.form.submit()" aria-label="{{ __('Supplier') }}">
						<option value="">{{ __('All suppliers') }}</option>
						@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) ($filters['supplier_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach
					</select>
				</div>
			</form>
		</div></div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Ordered') }}</th><th>{{ __('Order') }}</th><th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Items') }}</th><th class="text-end">{{ __('Estimate') }}</th><th>{{ __('Expected') }}</th><th>{{ __('Status') }}</th><th>{{ __('By') }}</th><th></th></tr></thead>
				<tbody>
				@forelse($orders as $o)
					<tr>
						<td>{{ $o->ordered_at->translatedFormat('d M Y') }}</td>
						<td>{{ $o->order_no }}</td>
						<td>{{ $o->supplier?->name ?: '-' }}</td>
						<td class="text-end">{{ $o->items_count }}</td>
						<td class="text-end">{{ $money($o->total) }}</td>
						<td>{{ $o->expected_on?->translatedFormat('d M Y') ?: '-' }}@if($o->isLate())<small class="d-block text-danger">{{ __('Late') }}</small>@endif</td>
						<td><span class="badge {{ $o->statusClass() }}">{{ $o->statusLabel() }}</span></td>
						<td>{{ $o->user?->name ?: '-' }}</td>
						<td class="text-nowrap">
							<a href="{{ route('purchase-orders.show', $o) }}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a>
							@if($canManage && $o->isOpen())
							<a href="{{ route('purchases.create', ['order' => $o->id]) }}" class="btn btn-sm btn-success">{{ __('Receive goods') }}</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="9" class="text-center text-muted py-4">{{ __('No orders here.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<div class="mt-2">{{ $orders->links() }}</div>
		</div></div>
	</div>
</div>
@endsection
