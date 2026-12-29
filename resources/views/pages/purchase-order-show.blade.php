@extends('layouts.app')

@section('title', 'Order ' . $order->order_no)

@push('styles')
<style>
	.po-head { display: flex; justify-content: space-between; gap: 20px; flex-wrap: wrap; }
	.po-head h3 { margin: 0; font-size: 22px; }
	.po-muted { color: #6b7280; font-size: 13px; }
	@media print {
		.d-print-none, .sidebar, .header { display: none !important; }
		.page-wrapper { margin: 0 !important; padding: 0 !important; }
		.card { border: 0 !important; box-shadow: none !important; }
	}
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty    = fn ($v) => \App\Models\Product::trimNumber($v);
	// A plain-text copy for WhatsApp / SMS
	$message = "Hello " . ($order->supplier?->name ?? '') . ",\n" . ($shop->shop_name ?: 'Our shop') . " order " . $order->order_no . ":\n"
		. $order->items->map(fn ($i, $n) => ($n + 1) . '. ' . $i->product_name . ' - ' . $qty($i->quantity))->implode("\n")
		. ($order->expected_on ? "\nPlease deliver by " . $order->expected_on->format('d M Y') . '.' : '')
		. ($order->note ? "\n" . $order->note : '') . "\nShukriya";
@endphp
<div class="page-wrapper">
	<div class="content">
		<div class="d-print-none">@include('partials.flash')</div>

		<div class="page-header d-print-none">
			<div class="page-title">
				<h4>Purchase order {{ $order->order_no }}</h4>
				<h6><span class="badge {{ $order->statusClass() }}">{{ $order->statusLabel() }}</span>@if($order->isLate()) <span class="text-danger">late, it was expected on {{ $order->expected_on->format('d M Y') }}</span>@endif</h6>
			</div>
			<div class="page-btn d-flex gap-2 flex-wrap">
				<a href="{{ route('purchase-orders') }}" class="btn btn-outline-secondary">All orders</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
				<button type="button" class="btn btn-outline-primary" id="po-copy">Copy as message</button>
				@if($canManage && $order->isEditable())
				<a href="{{ route('purchase-orders.edit', $order) }}" class="btn btn-outline-primary">Change</a>
				@endif
				@if($canManage && $order->isOpen())
				<a href="{{ route('purchases.create', ['order' => $order->id]) }}" class="btn btn-success">Receive goods</a>
				<form method="POST" action="{{ route('purchase-orders.cancel', $order) }}" class="d-inline"
				      data-confirm="{{ $order->status === 'partial' ? 'Close this order? What has not arrived yet will not be received on it.' : 'Cancel this order?' }}">
					@csrf
					<button class="btn btn-outline-danger">{{ $order->status === 'partial' ? 'Close order' : 'Cancel order' }}</button>
				</form>
				@endif
			</div>
		</div>

		<div class="card"><div class="card-body">
			<div class="po-head mb-3">
				<div>
					<h3>{{ $shop->shop_name }}</h3>
					<div class="po-muted">{{ $shop->address }} {{ $shop->phone ? '· ' . $shop->phone : '' }}</div>
					<h5 class="mt-3 mb-1">PURCHASE ORDER</h5>
					<div>No. <b>{{ $order->order_no }}</b> · {{ $order->ordered_at->format('d M Y') }}</div>
					@if($order->expected_on)<div>Deliver by <b>{{ $order->expected_on->format('d M Y') }}</b></div>@endif
				</div>
				<div class="text-end">
					<div class="po-muted">To</div>
					<b>{{ $order->supplier?->name }}</b>
					@if($order->supplier?->company)<div>{{ $order->supplier->company }}</div>@endif
					@if($order->supplier?->phone)<div>{{ $order->supplier->phone }}</div>@endif
				</div>
			</div>

			<div class="table-responsive"><table class="table">
				<thead><tr><th>#</th><th>Product</th><th class="text-end">Ordered</th><th class="text-end">Rate</th><th class="text-end">Amount</th>
					<th class="text-end">Arrived</th><th class="text-end d-print-none">Still to come</th></tr></thead>
				<tbody>
				@foreach($order->items as $n => $i)
					<tr>
						<td>{{ $n + 1 }}</td>
						<td>{{ $i->product_name }}</td>
						<td class="text-end">{{ $qty($i->quantity) }}</td>
						<td class="text-end">{{ $money($i->unit_cost) }}</td>
						<td class="text-end">{{ $money($i->line_total) }}</td>
						<td class="text-end">{{ $qty($i->received_quantity) }}</td>
						<td class="text-end d-print-none {{ $i->remaining() > 0 && $order->isOpen() ? 'text-danger fw-semibold' : '' }}">{{ $qty($i->remaining()) }}</td>
					</tr>
				@endforeach
				</tbody>
				<tfoot><tr><th colspan="4" class="text-end">Estimate</th><th class="text-end">{{ $money($order->total) }}</th><th colspan="2"></th></tr></tfoot>
			</table></div>

			@if($order->note)<p class="mb-1"><b>Note:</b> {{ $order->note }}</p>@endif
			<p class="po-muted mb-0">Ordered by {{ $order->user?->name ?? '-' }}@if($order->closed_at) · closed {{ $order->closed_at->format('d M Y') }}@endif</p>
		</div></div>

		@if($order->requests->isNotEmpty())
		<div class="card d-print-none"><div class="card-body">
			<h6>Staff requests on this order</h6>
			<ul class="mb-0">
				@foreach($order->requests as $r)
				<li>{{ $r->product_name }}{{ $r->quantity ? ' × ' . $qty($r->quantity) : '' }} — {{ $r->user?->name ?? 'someone' }} <span class="badge {{ $r->statusClass() }}">{{ $r->statusLabel() }}</span></li>
				@endforeach
			</ul>
		</div></div>
		@endif
	</div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('po-copy').addEventListener('click', function () {
	const text = @json($message);
	const done = () => { this.textContent = 'Copied ✓'; setTimeout(() => this.textContent = 'Copy as message', 2000); };
	const byHand = () => posAlert('Press Ctrl + C to copy it.', { title: 'Copy this message', copy: text });
	if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, byHand);
	else byHand();
});
</script>
@endpush

@push('scripts')
@include('partials.receipt.print-only', ['bill' => 'partials.receipt.bills.purchase-order'])
@endpush
