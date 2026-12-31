@php $design = $design ?? $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Return {{ $return->return_no }}</title>
    <style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
    @include('partials.auto-dismiss')
</head>

<body>
    <div class="toolbar">
        @include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">Print</button>
        <a href="{{ route('sales-returns') }}" class="light">Sales Returns</a>
        <a href="{{ route('sales-list') }}" class="light">Sales List</a>
        @if($size === 'a4')
        <a href="{{ route('sales-returns.receipt', $return) }}" class="light">Receipt</a>
        @else
        <a href="{{ route('sales-returns.receipt', [$return, 'size' => 'a4']) }}" class="light">A4</a>
        @endif
    </div>

    @if(session('status'))
    <div class="flash">{{ session('status') }}</div>
    @endif

	<div class="receipt">
		@php $num = fn ($v) => number_format((float) $v, 2); @endphp

@include('partials.receipt.header', ['title' => 'RETURN / REFUND'])

@include('partials.receipt.details', ['rows' => [
	'Return no' => $return->return_no,
	'Date'      => $return->returned_at?->format('d M Y, h:i A'),
	'Invoice'   => $return->sale?->invoice_no ?? '-',
	'Cashier'   => $return->user?->name ?? '-',
	'Customer'  => $return->sale?->customer_name,
	'Reason'    => $return->reason,
]])

@include('partials.receipt.items', ['items' => $return->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->refund_amount,
])])

		<div class="b-block b-side">
			<div class="b-row b-total"><span>REFUND</span><span>{{ $shop->money($return->refund_total) }}</span></div>
			<div class="b-row"><span>Method</span><span>{{ $return->refundMethodLabel() }}</span></div>
			@if($return->hasLedgerPart())
			@if($return->cashAmount() > 0)
			<div class="b-row"><span>Paid out</span><span>{{ $num($return->cashAmount()) }}</span></div>
			@endif
			<div class="b-row"><span>Taken off account</span><span>{{ $num($return->ledger_amount) }}</span></div>
			@endif
		</div>

		@if((float) ($return->sale?->discount ?? 0) > 0)
		<div class="b-small">Refund is net of the discount given on the original bill.</div>
		@endif

		<div class="b-sign"><span>Signature</span></div>
	</div>

@include('partials.receipt.print')
</body>

</html>
