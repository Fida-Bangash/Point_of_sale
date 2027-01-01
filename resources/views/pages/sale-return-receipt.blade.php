@php $design = $design ?? $shop->receiptDesign(); \App\Support\Language::forPrint($shop, $design); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">

<head>
    @include('partials.language')
    <meta charset="utf-8">
    <title>{{ __('Return :return_no', ['return_no' => $return->return_no]) }}</title>
    <style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
    @include('partials.auto-dismiss')
</head>

<body>
    <div class="toolbar">
        @include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">{{ __('Print') }}</button>
        <a href="{{ route('sales-returns') }}" class="light">{{ __('Sales Returns') }}</a>
        <a href="{{ route('sales-list') }}" class="light">{{ __('Sales List') }}</a>
        @if($size === 'a4')
        <a href="{{ route('sales-returns.receipt', $return) }}" class="light">{{ __('Receipt') }}</a>
        @else
        <a href="{{ route('sales-returns.receipt', [$return, 'size' => 'a4']) }}" class="light">A4</a>
        @endif
    </div>

    @if(session('status'))
    <div class="flash">{{ session('status') }}</div>
    @endif

	<div class="receipt">
		@php $num = fn ($v) => number_format((float) $v, 2); @endphp

@include('partials.receipt.header', ['title' => __('RETURN / REFUND')])

@include('partials.receipt.details', ['rows' => [
	__('Return no') => $return->return_no,
	__('Date')      => $return->returned_at?->translatedFormat('d M Y, h:i A'),
	__('Invoice')   => $return->sale?->invoice_no ?? '-',
	__('Cashier')   => $return->user?->name ?? '-',
	__('Customer')  => $return->sale?->customer_name,
	__('Reason')    => $return->reason,
]])

@include('partials.receipt.items', ['items' => $return->items->map(fn ($i) => [
	'name' => $i->product_name, 'qty' => $i->quantity, 'rate' => $i->unit_price, 'amount' => $i->refund_amount,
])])

		<div class="b-block b-side">
			<div class="b-row b-total"><span>{{ __('REFUND') }}</span><span>{{ $shop->money($return->refund_total) }}</span></div>
			<div class="b-row"><span>{{ __('Method') }}</span><span>{{ $return->refundMethodLabel() }}</span></div>
			@if($return->hasLedgerPart())
			@if($return->cashAmount() > 0)
			<div class="b-row"><span>{{ __('Paid out') }}</span><span>{{ $num($return->cashAmount()) }}</span></div>
			@endif
			<div class="b-row"><span>{{ __('Taken off account') }}</span><span>{{ $num($return->ledger_amount) }}</span></div>
			@endif
		</div>

		@if((float) ($return->sale?->discount ?? 0) > 0)
		<div class="b-small">{{ __('Refund is net of the discount given on the original bill.') }}</div>
		@endif

		<div class="b-sign"><span>{{ __('Signature') }}</span></div>
	</div>

@include('partials.receipt.print')
</body>

</html>
