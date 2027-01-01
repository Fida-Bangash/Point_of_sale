@php $num = fn ($v) => number_format((float) $v, 2); $back = (float) $purchase->returns->sum('total'); @endphp
@include('partials.receipt.header', ['title' => $purchase->voided_at ? ($purchase->void?->replaced_by_id ? __('Purchase (old version)') : __('Purchase - CANCELLED')) : __('Purchase')])
@include('partials.receipt.details', ['rows' => [
	__('Purchase no') => $purchase->purchase_no, __('Supplier') => $purchase->supplier?->name . ($purchase->supplier?->company ? ' - ' . $purchase->supplier->company : ''),
	__('Date') => $purchase->purchased_at->translatedFormat('d M Y, h:i A'), __('Phone') => $purchase->supplier?->phone,
	__('Supplier\'s bill no') => $purchase->bill_no, __('Entered by') => $purchase->user?->name,
]])
@include('partials.receipt.items', ['items' => $purchase->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_cost, 'amount' => $i->line_total,
	'note' => $i->expiry_date ? __('Expiry :expiry_date', ['expiry_date' => $i->expiry_date->translatedFormat('d M Y')]) : null,
])])
		<div class="b-side">
			@if((float) $purchase->discount > 0)
			<div class="b-row"><span>{{ __('Subtotal') }}</span><span>{{ $num($purchase->subtotal) }}</span></div>
			<div class="b-row"><span>{{ __('Discount') }}</span><span>- {{ $num($purchase->discount) }}</span></div>
			@endif
			<div class="b-row b-total"><span>{{ __('TOTAL') }}</span><span>{{ $shop->money($purchase->total) }}</span></div>
			<div class="b-row"><span>{{ __('Paid') }}{{ $purchase->account ? ' (' . $purchase->account->name . ')' : '' }}</span><span>{{ $num($purchase->paid) }}</span></div>
			@if((float) $purchase->due() > 0)<div class="b-row b-strong"><span>{{ __('Balance due') }}</span><span>{{ $num($purchase->due()) }}</span></div>@endif
			@if($back > 0)<div class="b-row"><span>{{ __('Goods returned') }}</span><span>- {{ $num($back) }}</span></div>@endif
		</div>
		@if($purchase->note)<div>{{ __('Note') }}: {{ $purchase->note }}</div>@endif
