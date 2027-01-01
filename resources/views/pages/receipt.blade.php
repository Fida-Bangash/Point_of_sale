@php
	$design = $design ?? $shop->receiptDesign(); \App\Support\Language::forPrint($shop, $design);
	$num    = fn ($v) => number_format((float) $v, 2);
	$tax    = (float) $sale->tax_amount > 0 ? $sale->tax_mode : null;
	$onTop  = $tax === \App\Models\ShopSetting::TAX_EXCLUSIVE;
@endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<title>{{ __('Receipt :invoice_no', ['invoice_no' => $sale->invoice_no]) }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
@unless($preview ?? false)
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">{{ __('Print') }}</button>
		<a href="{{ route('pos') }}">{{ __('New Sale') }}</a>
		<a href="{{ route('sales-list') }}" class="light">{{ __('Sales List') }}</a>
		@if($size === 'a4')
			<a href="{{ route('sales.receipt', $sale) }}" class="light">{{ __('Receipt') }}</a>
		@else
			<a href="{{ route('sales.receipt', [$sale, 'size' => 'a4']) }}" class="light">A4</a>
		@endif
	</div>
@endunless

	<div class="receipt">
@include('partials.receipt.header')

@include('partials.receipt.details', ['rows' => [
	__('Invoice')  => $sale->invoice_no,
	__('Date')     => $sale->sold_at?->translatedFormat('d M Y, h:i A'),
	__('Cashier')  => $design['show_cashier'] ? ($sale->user?->name ?? '-') : null,
	__('Customer') => $design['show_customer'] ? $sale->customer_name : null,
]])

@include('partials.receipt.items', ['items' => $sale->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->line_total,
])])

		<div class="b-block b-side">
			@if($design['show_item_count'])
			<div class="b-row"><span>{{ __('Items') }}</span><span>{{ __(':items (:items2 qty)', ['items' => $sale->items->count(), 'items2' => \App\Models\Product::trimNumber($sale->items->sum('quantity'))]) }}</span></div>
			@endif
			@if((float) $sale->discount > 0 || $onTop)
			<div class="b-row"><span>{{ __('Subtotal') }}</span><span>{{ $num($sale->subtotal) }}</span></div>
			@endif
			@if((float) $sale->discount > 0)
			<div class="b-row"><span>{{ __('Discount') }}</span><span>- {{ $num($sale->discount) }}</span></div>
			@if($sale->discount_note)<div class="b-small">{{ implode(' · ', array_map([\App\Support\Language::class, 'note'], explode(' · ', $sale->discount_note))) }}</div>@endif
			@endif
			@if($onTop)
			<div class="b-row"><span>{{ $sale->taxLabel() }}</span><span>+ {{ $num($sale->tax_amount) }}</span></div>
			@endif

			<div class="b-row b-total"><span>{{ __('TOTAL') }}</span><span>{{ $shop->money($sale->total) }}</span></div>

			@if($tax === \App\Models\ShopSetting::TAX_INCLUSIVE)
			<div class="b-row b-small"><span>{{ __('Includes :tax_label', ['tax_label' => $sale->taxLabel()]) }}</span><span>{{ $num($sale->tax_amount) }}</span></div>
			@endif
			@if((float) $sale->exchange_credit > 0)
			<div class="b-row"><span>{{ __('Exchange credit') }}</span><span>- {{ $num($sale->exchange_credit) }}</span></div>
			<div class="b-row"><span>{{ __('To pay') }}</span><span>{{ $num($sale->total - $sale->exchange_credit) }}</span></div>
			@endif
			<div class="b-row"><span>{{ $sale->payment_method === \App\Models\Sale::CREDIT_METHOD ? __('Paid now') : __('Paid (:method_label)', ['method_label' => $sale->methodLabel()]) }}</span><span>{{ $num($sale->paid) }}</span></div>
			@if((float) $sale->change_amount > 0)
			<div class="b-row"><span>{{ __('Change (money back)') }}</span><span>{{ $num($sale->change_amount) }}</span></div>
			@endif
		</div>

		{{-- Customer account: only for a registered customer who has a balance or took credit on this bill --}}
		@if($sale->showsAccountSummary())
		<div class="b-block b-side">
			<div class="b-row"><span>{{ __('Previous balance') }}</span><span>{{ $num($sale->previous_balance) }}</span></div>
			<div class="b-row"><span>{{ __('Credit on this bill') }}</span><span>{{ $num($sale->credit_amount) }}</span></div>
			<div class="b-row b-strong"><span>{{ __('New balance') }}</span><span>{{ $shop->money($sale->balanceAfter()) }}</span></div>
		</div>
		@endif

		@if($shop->receipt_footer)
		<div class="b-foot">
			<div>{!! nl2br(e($shop->receipt_footer)) !!}</div>
		</div>
		@endif

		@if($design['show_barcode'])
		<div class="barcode">{!! \App\Support\Barcode::code128Svg($sale->invoice_no) !!}<div>{{ $sale->invoice_no }}</div></div>
		@endif
	</div>

@include('partials.receipt.print')
@can('pos.use')
<script src="{{ asset('assets/js/barcode-scan.js') }}?v={{ @filemtime(public_path('assets/js/barcode-scan.js')) }}"></script>
<script>
	// The next customer's first scan opens a new bill with that product in it
	BarcodeScan.on(function (code) { location.href = @json(route('pos')) + '?' + new URLSearchParams({ scan: code }); });
</script>
@endcan
</body>
</html>
