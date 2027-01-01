@php $design = $design ?? $shop->receiptDesign(); \App\Support\Language::forPrint($shop, $design); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<title>{{ __('Payment receipt :receipt_no', ['receipt_no' => $entry->receipt_no]) }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
@php
	// 1500 -> "Rs 1,500.00 (owes)", -200 -> "Rs 200.00 (advance)", 0 -> "Rs 0.00"
	$bal = fn ($v) => $shop->money(abs((float) $v)) . ((float) $v > 0 ? ' (' . __('owes') . ')' : ((float) $v < 0 ? ' (' . __('advance') . ')' : ''));
	$received = abs((float) $entry->amount);
	$before   = $entry->previous_balance;
	$after    = $entry->balanceAfter();
@endphp
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">{{ __('Print') }}</button>
		<a href="{{ route('customers.ledger', $customer) }}" class="light">{{ __('Ledger') }}</a>
		@if($size === 'a4')
			<a href="{{ route('customers.payments.receipt', [$customer, $entry]) }}" class="light">{{ __('Receipt') }}</a>
		@else
			<a href="{{ route('customers.payments.receipt', [$customer, $entry, 'size' => 'a4']) }}" class="light">A4</a>
		@endif
	</div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => __('PAYMENT RECEIPT')])

		@if($cancelledBy)
		<div class="cancelled">{{ __('CANCELLED') }}</div>
		@endif

@include('partials.receipt.details', ['rows' => [
	__('Receipt')  => $entry->receipt_no,
	__('Date')     => $entry->entry_date->translatedFormat('d M Y, h:i A'),
	__('Customer') => $customer->name,
	__('Phone')    => $customer->phone,
	__('Cashier')  => $entry->user?->name ?? '-',
	__('Method')   => $entry->methodLabel(),
]])

		<div class="b-block b-side">
			@if($before !== null)
			<div class="b-row"><span>{{ __('Previous balance') }}</span><span>{{ $bal($before) }}</span></div>
			@endif
			<div class="b-row b-total"><span>{{ __('RECEIVED') }}</span><span>{{ $shop->money($received) }}</span></div>
			@if($after !== null)
			<div class="b-row b-strong"><span>{{ __('New balance') }}</span><span>{{ $bal($after) }}</span></div>
			@endif
		</div>

		@if($entry->note)
		<div class="b-block">{{ __('Note') }}: {{ \App\Support\Language::note($entry->note) }}</div>
		@endif

		@if($cancelledBy)
		<div class="b-block">
			{{ __('Cancelled on :entry_date by :user.', ['entry_date' => $cancelledBy->entry_date->translatedFormat('d M Y, h:i A'), 'user' => $cancelledBy->user?->name ?? '-']) }}<br>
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
