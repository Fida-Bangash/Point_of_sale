@php $num = fn ($v) => number_format((float) $v, 2); $back = (float) $purchase->returns->sum('total'); @endphp
@include('partials.receipt.header', ['title' => $purchase->voided_at ? ($purchase->void?->replaced_by_id ? 'Purchase (old version)' : 'Purchase - CANCELLED') : 'Purchase'])
@include('partials.receipt.details', ['rows' => [
	'Purchase no' => $purchase->purchase_no, 'Supplier' => $purchase->supplier?->name . ($purchase->supplier?->company ? ' - ' . $purchase->supplier->company : ''),
	'Date' => $purchase->purchased_at->format('d M Y, h:i A'), 'Phone' => $purchase->supplier?->phone,
	"Supplier's bill no" => $purchase->bill_no, 'Entered by' => $purchase->user?->name,
]])
@include('partials.receipt.items', ['items' => $purchase->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_cost, 'amount' => $i->line_total,
	'note' => $i->expiry_date ? 'Expiry ' . $i->expiry_date->format('d M Y') : null,
])])
		<div class="b-side">
			@if((float) $purchase->discount > 0)
			<div class="b-row"><span>Subtotal</span><span>{{ $num($purchase->subtotal) }}</span></div>
			<div class="b-row"><span>Discount</span><span>- {{ $num($purchase->discount) }}</span></div>
			@endif
			<div class="b-row b-total"><span>TOTAL</span><span>{{ $shop->money($purchase->total) }}</span></div>
			<div class="b-row"><span>Paid{{ $purchase->account ? ' (' . $purchase->account->name . ')' : '' }}</span><span>{{ $num($purchase->paid) }}</span></div>
			@if((float) $purchase->due() > 0)<div class="b-row b-strong"><span>Balance due</span><span>{{ $num($purchase->due()) }}</span></div>@endif
			@if($back > 0)<div class="b-row"><span>Goods returned</span><span>- {{ $num($back) }}</span></div>@endif
		</div>
		@if($purchase->note)<div>Note: {{ $purchase->note }}</div>@endif
