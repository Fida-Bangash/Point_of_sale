@include('partials.receipt.header', ['title' => 'Purchase order'])
@include('partials.receipt.details', ['rows' => [
	'Order no' => $order->order_no, 'Supplier' => $order->supplier?->name . ($order->supplier?->company ? ' - ' . $order->supplier->company : ''),
	'Date' => $order->ordered_at->format('d M Y'), 'Phone' => $order->supplier?->phone,
	'Deliver by' => $order->expected_on?->format('d M Y'), 'Ordered by' => $order->user?->name,
]])
@include('partials.receipt.items', ['items' => $order->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_cost, 'amount' => $i->line_total,
	'note' => (float) $i->received_quantity > 0 ? 'Arrived: ' . \App\Models\Product::trimNumber($i->received_quantity) : null,
])])
		<div class="b-side"><div class="b-row b-total"><span>ESTIMATE</span><span>{{ $shop->money($order->total) }}</span></div></div>
		@if($order->note)<div>Note: {{ $order->note }}</div>@endif
		<div class="b-sign"><span>Signature</span></div>
