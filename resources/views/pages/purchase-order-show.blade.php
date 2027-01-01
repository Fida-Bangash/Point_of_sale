@extends('layouts.app')

@section('title', __('Order :order_no', ['order_no' => $order->order_no]))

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
	$message = implode("\n", array_filter([
		__('Hello :supplier,', ['supplier' => $order->supplier?->name ?? '']),
		__(':shop_name order :order_no:', ['shop_name' => $shop->shop_name ?: __('Our shop'), 'order_no' => $order->order_no]),
		...$order->items->map(fn ($i, $n) => ($n + 1) . '. ' . $i->product_name . ' - ' . $qty($i->quantity)),
		$order->expected_on ? __('Please deliver by :date.', ['date' => $order->expected_on->translatedFormat('d M Y')]) : null,
		$order->note,
		__('Thank you'),
	]));
@endphp
<div class="page-wrapper">
	<div class="content">
		<div class="d-print-none">@include('partials.flash')</div>

		<div class="page-header d-print-none">
			<div class="page-title">
				<h4>{{ __('Purchase order :order_no', ['order_no' => $order->order_no]) }}</h4>
				<h6><span class="badge {{ $order->statusClass() }}">{{ $order->statusLabel() }}</span>@if($order->isLate()) <span class="text-danger">{{ __('late, it was expected on :expected_on', ['expected_on' => $order->expected_on->translatedFormat('d M Y')]) }}</span>@endif</h6>
			</div>
			<div class="page-btn d-flex gap-2 flex-wrap">
				<a href="{{ route('purchase-orders') }}" class="btn btn-outline-secondary">{{ __('All orders') }}</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
				<button type="button" class="btn btn-outline-primary" id="po-copy">{{ __('Copy as message') }}</button>
				@if($canManage && $order->isEditable())
				<a href="{{ route('purchase-orders.edit', $order) }}" class="btn btn-outline-primary">{{ __('Change') }}</a>
				@endif
				@if($canManage && $order->isOpen())
				<a href="{{ route('purchases.create', ['order' => $order->id]) }}" class="btn btn-success">{{ __('Receive goods') }}</a>
				<form method="POST" action="{{ route('purchase-orders.cancel', $order) }}" class="d-inline"
				      data-confirm="{{ $order->status === 'partial' ? __('Close this order? What has not arrived yet will not be received on it.') : __('Cancel this order?') }}">
					@csrf
					<button class="btn btn-outline-danger">{{ $order->status === 'partial' ? __('Close order') : __('Cancel order') }}</button>
				</form>
				@endif
			</div>
		</div>

		<div class="card"><div class="card-body">
			<div class="po-head mb-3">
				<div>
					<h3>{{ $shop->shop_name }}</h3>
					<div class="po-muted">{{ $shop->address }} {{ $shop->phone ? '· ' . $shop->phone : '' }}</div>
					<h5 class="mt-3 mb-1">{{ __('PURCHASE ORDER') }}</h5>
					<div>{!! __('No. <b>:order_no</b>', ['order_no' => e($order->order_no)]) !!} · {{ $order->ordered_at->translatedFormat('d M Y') }}</div>
					@if($order->expected_on)<div>{!! __('Deliver by <b>:expected_on</b>', ['expected_on' => e($order->expected_on->translatedFormat('d M Y'))]) !!}</div>@endif
				</div>
				<div class="text-end">
					<div class="po-muted">{{ __('To') }}</div>
					<b>{{ $order->supplier?->name }}</b>
					@if($order->supplier?->company)<div>{{ $order->supplier->company }}</div>@endif
					@if($order->supplier?->phone)<div>{{ $order->supplier->phone }}</div>@endif
				</div>
			</div>

			<div class="table-responsive"><table class="table">
				<thead><tr><th>#</th><th>{{ __('Product') }}</th><th class="text-end">{{ __('Ordered') }}</th><th class="text-end">{{ __('Rate') }}</th><th class="text-end">{{ __('Amount') }}</th>
					<th class="text-end">{{ __('Arrived') }}</th><th class="text-end d-print-none">{{ __('Still to come') }}</th></tr></thead>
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
				<tfoot><tr><th colspan="4" class="text-end">{{ __('Estimate') }}</th><th class="text-end">{{ $money($order->total) }}</th><th colspan="2"></th></tr></tfoot>
			</table></div>

			@if($order->note)<p class="mb-1"><b>{{ __('Note') }}:</b> {{ $order->note }}</p>@endif
			<p class="po-muted mb-0">{{ __('Ordered by :user', ['user' => $order->user?->name ?? '-']) }}@if($order->closed_at) · {{ __('closed :closed_at', ['closed_at' => $order->closed_at->translatedFormat('d M Y')]) }}@endif</p>
		</div></div>

		@if($order->requests->isNotEmpty())
		<div class="card d-print-none"><div class="card-body">
			<h6>{{ __('Staff requests on this order') }}</h6>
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
	const done = () => { this.textContent = __('Copied ✓'); setTimeout(() => this.textContent = __('Copy as message'), 2000); };
	const byHand = () => posAlert(__('Press Ctrl + C to copy it.'), { title: __('Copy this message'), copy: text });
	if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, byHand);
	else byHand();
});
</script>
@endpush

@push('scripts')
@include('partials.receipt.print-only', ['bill' => 'partials.receipt.bills.purchase-order'])
@endpush
