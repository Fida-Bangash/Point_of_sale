@php $design = $design ?? $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Exchange {{ $exchange->exchange_no }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
    @include('partials.auto-dismiss')
</head>
<body>
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">Print</button>
		<a href="{{ route('exchanges') }}" class="light">Exchanges</a>
		<a href="{{ route('sales-list') }}" class="light">Sales List</a>
		@if($size === 'a4')
			<a href="{{ route('exchanges.receipt', $exchange) }}" class="light">Receipt</a>
		@else
			<a href="{{ route('exchanges.receipt', [$exchange, 'size' => 'a4']) }}" class="light">A4</a>
		@endif
	</div>

	@if(session('status'))
	<div class="flash">{{ session('status') }}</div>
	@endif

	<div class="receipt">
		@php $num = fn ($v) => number_format((float) $v, 2); @endphp

@include('partials.receipt.header', ['title' => 'EXCHANGE'])

@include('partials.receipt.details', ['rows' => [
	'Exchange'     => $exchange->exchange_no,
	'Date'         => $exchange->exchanged_at?->format('d M Y, h:i A'),
	'Old invoice'  => $exchange->originalSale?->invoice_no ?? '-',
	'New invoice'  => $exchange->newSale?->invoice_no ?? '-',
	'Cashier'      => $exchange->user?->name ?? '-',
	'Customer'     => $exchange->originalSale?->customer_name,
]])

		<div class="b-section">GOODS RETURNED</div>
@include('partials.receipt.items', ['items' => collect($exchange->saleReturn?->items)->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->refund_amount,
])])
		<div class="b-block b-side">
			<div class="b-row b-strong"><span>Returned value</span><span>{{ $num($exchange->returned_value) }}</span></div>
		</div>

		<div class="b-section">NEW GOODS</div>
@include('partials.receipt.items', ['items' => collect($exchange->newSale?->items)->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->line_total,
])])
		<div class="b-block b-side">
			@if((float) ($exchange->newSale?->discount ?? 0) > 0)
			<div class="b-row"><span>Discount</span><span>- {{ $num($exchange->newSale->discount) }}</span></div>
			@endif
			<div class="b-row b-strong"><span>New goods total</span><span>{{ $num($exchange->new_value) }}</span></div>

			@if($exchange->totalDue() > 0)
			<div class="b-row b-total"><span>CUSTOMER PAYS</span><span>{{ $shop->money($exchange->totalDue()) }}</span></div>
			@if((float) $exchange->ledger_in > 0)
			<div class="b-row"><span>Paid now</span><span>{{ $num($exchange->cash_in) }}</span></div>
			<div class="b-row"><span>Added to account</span><span>{{ $num($exchange->ledger_in) }}</span></div>
			@endif
			@if($exchange->newSale && (float) $exchange->newSale->change_amount > 0)
			<div class="b-row"><span>Received</span><span>{{ $num($exchange->newSale->paid) }}</span></div>
			<div class="b-row"><span>Change</span><span>{{ $num($exchange->newSale->change_amount) }}</span></div>
			@endif
			@elseif($exchange->totalRefund() > 0)
			<div class="b-row b-total"><span>REFUND</span><span>{{ $shop->money($exchange->totalRefund()) }}</span></div>
			@if((float) $exchange->ledger_out > 0)
			@if((float) $exchange->cash_out > 0)
			<div class="b-row"><span>Paid out</span><span>{{ $num($exchange->cash_out) }}</span></div>
			@endif
			<div class="b-row"><span>Credited to account</span><span>{{ $num($exchange->ledger_out) }}</span></div>
			@endif
			@else
			<div class="b-row b-total"><span>EVEN EXCHANGE</span><span>{{ $shop->money(0) }}</span></div>
			@endif
			<div class="b-row"><span>Method</span><span>{{ $exchange->paymentLabel() }}</span></div>
		</div>

		<div class="b-sign"><span>Signature</span></div>
	</div>

@include('partials.receipt.print')
</body>
</html>
