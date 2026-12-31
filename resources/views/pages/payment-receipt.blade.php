@php $design = $design ?? $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Payment receipt {{ $entry->receipt_no }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
@php
	// 1500 -> "Rs 1,500.00 (owes)", -200 -> "Rs 200.00 (advance)", 0 -> "Rs 0.00"
	$bal = fn ($v) => $shop->money(abs((float) $v)) . ((float) $v > 0 ? ' (owes)' : ((float) $v < 0 ? ' (advance)' : ''));
	$received = abs((float) $entry->amount);
	$before   = $entry->previous_balance;
	$after    = $entry->balanceAfter();
@endphp
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">Print</button>
		<a href="{{ route('customers.ledger', $customer) }}" class="light">Ledger</a>
		@if($size === 'a4')
			<a href="{{ route('customers.payments.receipt', [$customer, $entry]) }}" class="light">Receipt</a>
		@else
			<a href="{{ route('customers.payments.receipt', [$customer, $entry, 'size' => 'a4']) }}" class="light">A4</a>
		@endif
	</div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => 'PAYMENT RECEIPT'])

		@if($cancelledBy)
		<div class="cancelled">CANCELLED</div>
		@endif

@include('partials.receipt.details', ['rows' => [
	'Receipt'  => $entry->receipt_no,
	'Date'     => $entry->entry_date->format('d M Y, h:i A'),
	'Customer' => $customer->name,
	'Phone'    => $customer->phone,
	'Cashier'  => $entry->user?->name ?? '-',
	'Method'   => $entry->methodLabel(),
]])

		<div class="b-block b-side">
			@if($before !== null)
			<div class="b-row"><span>Previous balance</span><span>{{ $bal($before) }}</span></div>
			@endif
			<div class="b-row b-total"><span>RECEIVED</span><span>{{ $shop->money($received) }}</span></div>
			@if($after !== null)
			<div class="b-row b-strong"><span>New balance</span><span>{{ $bal($after) }}</span></div>
			@endif
		</div>

		@if($entry->note)
		<div class="b-block">Note: {{ $entry->note }}</div>
		@endif

		@if($cancelledBy)
		<div class="b-block">
			Cancelled on {{ $cancelledBy->entry_date->format('d M Y, h:i A') }} by {{ $cancelledBy->user?->name ?? '-' }}.<br>
			{{ $cancelledBy->note }}
		</div>
		@endif

		@if($shop->receipt_footer)
		<div class="b-foot">{!! nl2br(e($shop->receipt_footer)) !!}</div>
		@endif
	</div>

@include('partials.receipt.print')
</body>
</html>
