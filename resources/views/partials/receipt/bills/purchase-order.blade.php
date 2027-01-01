@include('partials.receipt.header', ['title' => __('Purchase order')])
@include('partials.receipt.details', ['rows' => [
	__('Order no') => $order->order_no, __('Supplier') => $order->supplier?->name . ($order->supplier?->company ? ' - ' . $order->supplier->company : ''),
	__('Date') => $order->ordered_at->translatedFormat('d M Y'), __('Phone') => $order->supplier?->phone,
	__('Deliver by') => $order->expected_on?->translatedFormat('d M Y'), __('Ordered by') => $order->user?->name,
]])
@include('partials.receipt.items', ['items' => $order->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_cost, 'amount' => $i->line_total,
	'note' => (float) $i->received_quantity > 0 ? __('Arrived') . ': ' . \App\Models\Product::trimNumber($i->received_quantity) : null,
])])
		<div class="b-side"><div class="b-row b-total"><span>{{ __('ESTIMATE') }}</span><span>{{ $shop->money($order->total) }}</span></div></div>
		@if($order->note)<div>{{ __('Note') }}: {{ $order->note }}</div>@endif
		<div class="b-sign"><span>{{ __('Signature') }}</span></div>
