@php
	$design = $design ?? $shop->receiptDesign();
	$num    = fn ($v) => number_format((float) $v, 2);
	$tax    = (float) $sale->tax_amount > 0 ? $sale->tax_mode : null;
	$onTop  = $tax === \App\Models\ShopSetting::TAX_EXCLUSIVE;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Receipt {{ $sale->invoice_no }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
@unless($preview ?? false)
	<div class="toolbar">
		<button type="button" onclick="posPrint()">Print</button>
		<a href="{{ route('pos') }}">New Sale</a>
		<a href="{{ route('sales-list') }}" class="light">Sales List</a>
		@if($size === 'a4')
			<a href="{{ route('sales.receipt', $sale) }}" class="light">Receipt</a>
		@else
			<a href="{{ route('sales.receipt', [$sale, 'size' => 'a4']) }}" class="light">A4</a>
		@endif
	</div>
@endunless

	<div class="receipt">
@include('partials.receipt.header')

@include('partials.receipt.details', ['rows' => [
	'Invoice'  => $sale->invoice_no,
	'Date'     => $sale->sold_at?->format('d M Y, h:i A'),
	'Cashier'  => $design['show_cashier'] ? ($sale->user?->name ?? '-') : null,
	'Customer' => $design['show_customer'] ? $sale->customer_name : null,
]])

@include('partials.receipt.items', ['items' => $sale->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->line_total, 'less' => $i->discount,
])])

		<div class="b-block b-side">
			@if($design['show_item_count'])
			<div class="b-row"><span>Items</span><span>{{ $sale->items->count() }} ({{ \App\Models\Product::trimNumber($sale->items->sum('quantity')) }} qty)</span></div>
			@endif
			@if((float) $sale->discount > 0 || $onTop)
			<div class="b-row"><span>Subtotal</span><span>{{ $num($sale->subtotal) }}</span></div>
			@endif
			@if((float) $sale->discount > 0)
			<div class="b-row"><span>Discount</span><span>- {{ $num($sale->discount) }}</span></div>
			@if($sale->discount_note)<div class="b-small">{{ $sale->discount_note }}</div>@endif
			@endif
			@if($onTop)
			<div class="b-row"><span>{{ $sale->taxLabel() }}</span><span>+ {{ $num($sale->tax_amount) }}</span></div>
			@endif

			<div class="b-row b-total"><span>TOTAL</span><span>{{ $shop->money($sale->total) }}</span></div>

			@if($tax === \App\Models\ShopSetting::TAX_INCLUSIVE)
			<div class="b-row b-small"><span>Includes {{ $sale->taxLabel() }}</span><span>{{ $num($sale->tax_amount) }}</span></div>
			@endif
			@if((float) $sale->exchange_credit > 0)
			<div class="b-row"><span>Exchange credit</span><span>- {{ $num($sale->exchange_credit) }}</span></div>
			<div class="b-row"><span>To pay</span><span>{{ $num($sale->total - $sale->exchange_credit) }}</span></div>
			@endif
			<div class="b-row"><span>{{ $sale->payment_method === \App\Models\Sale::CREDIT_METHOD ? 'Paid now' : 'Paid (' . $sale->methodLabel() . ')' }}</span><span>{{ $num($sale->paid) }}</span></div>
			@if((float) $sale->change_amount > 0)
			<div class="b-row"><span>Change</span><span>{{ $num($sale->change_amount) }}</span></div>
			@endif
		</div>

		{{-- Customer account: only for a registered customer who has a balance or took credit on this bill --}}
		@if($sale->showsAccountSummary())
		<div class="b-block b-side">
			<div class="b-row"><span>Previous balance</span><span>{{ $num($sale->previous_balance) }}</span></div>
			<div class="b-row"><span>Credit on this bill</span><span>{{ $num($sale->credit_amount) }}</span></div>
			<div class="b-row b-strong"><span>New balance</span><span>{{ $shop->money($sale->balanceAfter()) }}</span></div>
		</div>
		@endif

		@php $saved = $design['show_savings'] && (float) $sale->discount > 0; @endphp
		@if($saved || $shop->receipt_footer)
		<div class="b-foot">
			@if($saved)<div class="b-strong">You saved {{ $shop->money($sale->discount) }}</div>@endif
			@if($shop->receipt_footer)<div>{!! nl2br(e($shop->receipt_footer)) !!}</div>@endif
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
