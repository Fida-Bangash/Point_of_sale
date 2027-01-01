@extends('layouts.app')

@section('title', __('Purchase Requests'))

@push('styles')
<style>
	.pr-sub { display: block; color: #6b7280; font-size: 12px; }
	.pr-low { color: #b42318; }
</style>
@endpush

@section('content')
@php
	$qty  = fn ($v) => \App\Models\Product::trimNumber($v);
	$tabs = [...array_map('__', \App\Models\PurchaseRequest::STATUSES), 'all' => __('All')];
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Purchase Requests') }}</h4>
				<h6>{{ $seeAll ? __('Goods the staff have asked for. Turn them into a purchase order, or turn them down.') : __('Ask the office for goods that are finishing or that customers want.') }}</h6>
			</div>
			@if($canManage)
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('reorder') }}" class="btn btn-outline-secondary">{{ __('What to order') }}</a>
				<a href="{{ route('purchase-orders') }}" class="btn btn-outline-secondary">{{ __('Purchase orders') }}</a>
			</div>
			@endif
		</div>

		{{-- Ask for goods --}}
		<div class="card"><div class="card-body">
			<h6 class="mb-3">{{ __('Ask for goods') }}</h6>
			<form method="POST" action="{{ route('purchase-requests.store') }}" class="row g-2 align-items-end">
				@csrf
				<div class="col-md-4">
					<label class="form-label">{{ __('Product') }}</label>
					<select name="product_id" id="pr-product" class="form-select">
						<option value="">{{ __('Choose a product…') }}</option>
						@foreach($products as $p)
						<option value="{{ $p->id }}" @selected((int) old('product_id') === $p->id)>{{ $p->name . (($p->sku ?: $p->barcode) ? ' (' . ($p->sku ?: $p->barcode) . ')' : '') . ' — ' . __('stock :count', ['count' => $qty($p->quantity)]) }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-3">
					<label class="form-label">…{{ __('or a new item') }}</label>
					<input type="text" name="product_name" maxlength="255" class="form-control" placeholder="{{ __('Not in the list? Write its name') }}" value="{{ old('product_name') }}">
				</div>
				<div class="col-md-1">
					<label class="form-label">{{ __('Qty') }}</label>
					<input type="number" name="quantity" step="0.001" min="0" class="form-control" value="{{ old('quantity') }}">
				</div>
				<div class="col-md-3">
					<label class="form-label">{{ __('Note') }}</label>
					<input type="text" name="note" maxlength="500" class="form-control" placeholder="{{ __('e.g. customer asked twice') }}" value="{{ old('note') }}">
				</div>
				<div class="col-md-1 d-grid"><button class="btn btn-primary">{{ __('Send') }}</button></div>
			</form>
		</div></div>

		<div class="card"><div class="card-body">
			<div class="btn-group mb-3 flex-wrap" role="group">
				@foreach($tabs as $k => $label)
				<a href="{{ route('purchase-requests', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-outline-primary' }}">
					{{ $label }}@if($k !== 'all' && ($counts[$k] ?? 0)) ({{ $counts[$k] }})@endif</a>
				@endforeach
			</div>

			<form method="GET" action="{{ route('purchase-orders.create') }}" id="pr-order-form"></form>

			<div class="table-responsive"><table class="table">
				<thead><tr>
					@if($canManage && $status === 'pending')<th style="width:30px"></th>@endif
					<th>{{ __('When') }}</th><th>{{ __('Request') }}</th><th>{{ __('Item') }}</th><th class="text-end">{{ __('Qty') }}</th><th>{{ __('Asked by') }}</th><th>{{ __('Status') }}</th><th></th>
				</tr></thead>
				<tbody>
				@forelse($list as $r)
					<tr>
						@if($canManage && $status === 'pending')
						<td>@if($r->product_id)<input type="checkbox" class="form-check-input" name="requests[]" value="{{ $r->id }}" form="pr-order-form">@endif</td>
						@endif
						<td class="text-nowrap">{{ $r->requested_at->translatedFormat('d M Y') }}<span class="pr-sub">{{ $r->requested_at->format('h:i A') }}</span></td>
						<td>{{ $r->request_no }}</td>
						<td>{{ $r->product_name }}
							@if($r->product)<span class="pr-sub {{ (float) $r->product->quantity <= (float) $r->product->alert_quantity ? 'pr-low' : '' }}">{{ __('In stock') }}: {{ $qty($r->product->quantity) }}</span>
							@else<span class="pr-sub">{{ __('New item (not in products)') }}</span>@endif
							@if($r->note)<span class="pr-sub">“{{ $r->note }}”</span>@endif
						</td>
						<td class="text-end">{{ $r->quantity ? $qty($r->quantity) : '-' }}</td>
						<td>{{ $r->user?->name ?? '-' }}</td>
						<td><span class="badge {{ $r->statusClass() }}">{{ $r->statusLabel() }}</span>
							@if($r->order)<span class="pr-sub"><a href="{{ route('purchase-orders.show', $r->order) }}">{{ $r->order->order_no }}</a></span>@endif
							@if($r->reply)<span class="pr-sub">{{ $r->handler?->name ? $r->handler->name . ': ' : '' }}{{ $r->reply }}</span>@endif
						</td>
						<td class="text-nowrap">
							@if($r->status === 'pending' && $canManage)
							<form method="POST" action="{{ route('purchase-requests.reject', $r) }}" class="d-inline-flex gap-1">
								@csrf
								<input type="text" name="reply" maxlength="500" class="form-control form-control-sm" placeholder="{{ __('Reason (optional)') }}" style="width:150px">
								<button class="btn btn-sm btn-outline-danger">{{ __('Turn down') }}</button>
							</form>
							@endif
							@if($r->status === 'pending' && (int) $r->user_id === auth()->id())
							<form method="POST" action="{{ route('purchase-requests.withdraw', $r) }}" class="d-inline" data-confirm="{{ __('Take back this request?') }}">
								@csrf @method('DELETE')
								<button class="btn btn-sm btn-outline-secondary">{{ __('Take back') }}</button>
							</form>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="8" class="text-center text-muted py-4">{{ __('No requests here.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>

			@if($canManage && $status === 'pending' && $list->isNotEmpty())
			<button type="submit" form="pr-order-form" class="btn btn-primary mt-2">{{ __('Make a purchase order from the ticked ones') }}</button>
			<small class="text-muted d-block mt-1">{{ __('A new item must first be added on the Products page before it can go on an order.') }}</small>
			@endif
			<div class="mt-2">{{ $list->links() }}</div>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
	if (window.jQuery && jQuery.fn.select2) jQuery('#pr-product').select2({ width: '100%' });
});
</script>
@endpush
