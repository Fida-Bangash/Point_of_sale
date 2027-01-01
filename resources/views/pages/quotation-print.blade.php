@php $size = 'a4'; $design = $shop->receiptDesign(); \App\Support\Language::forPrint($shop, $design); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ $quotation->quotation_no }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="toolbar">@include('partials.back', ['toolbar' => true]) <button type="button" onclick="window.print()">{{ __('Print') }}</button></div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => __('QUOTATION')])

@include('partials.receipt.details', ['rows' => [
	__('Quotation no') => $quotation->quotation_no,
	__('Customer')     => $quotation->customer_name ?: __('Walk-in customer'),
	__('Date')         => $quotation->quoted_at?->translatedFormat('d M Y'),
	__('Valid until')  => $quotation->valid_until?->translatedFormat('d M Y') ?? '-',
	__('Prepared by')  => $quotation->user?->name,
]])

@include('partials.receipt.items', ['items' => $quotation->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->line_total,
])])

		<div class="b-side">
			@if((float) $quotation->discount > 0)
			<div class="b-row"><span>{{ __('Subtotal') }}</span><span>{{ number_format((float) $quotation->subtotal, 2) }}</span></div>
			<div class="b-row"><span>{{ __('Discount') }}</span><span>- {{ number_format((float) $quotation->discount, 2) }}</span></div>
			@endif
			<div class="b-row b-total"><span>{{ __('TOTAL') }}</span><span>{{ $shop->money($quotation->total) }}</span></div>
		</div>

		@if($quotation->note)<p>{{ __('Note') }}: {{ $quotation->note }}</p>@endif
		<p class="b-small">
			{{ __('These rates are valid until :valid_until and are subject to stock availability. This is a quotation, not a tax invoice.', ['valid_until' => $quotation->valid_until?->translatedFormat('d M Y') ?? __('further notice')]) }}
		</p>

		<div class="b-sign"><span>{{ __('Authorised signature') }}</span><span>{{ __('Customer acceptance') }}</span></div>
	</div>
</body>
</html>
