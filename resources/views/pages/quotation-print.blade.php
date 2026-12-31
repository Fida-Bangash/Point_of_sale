@php $size = 'a4'; $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ $quotation->quotation_no }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="toolbar">@include('partials.back', ['toolbar' => true]) <button type="button" onclick="window.print()">Print</button></div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => 'QUOTATION'])

@include('partials.receipt.details', ['rows' => [
	'Quotation no' => $quotation->quotation_no,
	'Customer'     => $quotation->customer_name ?: 'Walk-in customer',
	'Date'         => $quotation->quoted_at?->format('d M Y'),
	'Valid until'  => $quotation->valid_until?->format('d M Y') ?? '-',
	'Prepared by'  => $quotation->user?->name,
]])

@include('partials.receipt.items', ['items' => $quotation->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->line_total,
])])

		<div class="b-side">
			@if((float) $quotation->discount > 0)
			<div class="b-row"><span>Subtotal</span><span>{{ number_format((float) $quotation->subtotal, 2) }}</span></div>
			<div class="b-row"><span>Discount</span><span>- {{ number_format((float) $quotation->discount, 2) }}</span></div>
			@endif
			<div class="b-row b-total"><span>TOTAL</span><span>{{ $shop->money($quotation->total) }}</span></div>
		</div>

		@if($quotation->note)<p>Note: {{ $quotation->note }}</p>@endif
		<p class="b-small">
			These rates are valid until {{ $quotation->valid_until?->format('d M Y') ?? 'further notice' }}
			and are subject to stock availability. This is a quotation, not a tax invoice.
		</p>

		<div class="b-sign"><span>Authorised signature</span><span>Customer acceptance</span></div>
	</div>
</body>
</html>
