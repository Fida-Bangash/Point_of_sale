@php $size = 'a4'; $design = $shop->receiptDesign(); \App\Support\Language::forPrint($shop, $design); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ __('Statement :customer', ['customer' => $customer->name]) }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$m = fn ($c) => \App\Support\Cents::format($c);
	$s = $statement;
@endphp
<body>
	<div class="toolbar">@include('partials.back', ['toolbar' => true]) <button type="button" onclick="window.print()">{{ __('Print / Save as PDF') }}</button></div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => __('CUSTOMER STATEMENT')])

@include('partials.receipt.details', ['rows' => [
	__('Customer') => $customer->name,
	__('Period')   => __(':from to :to', ['from' => $from ? $from->translatedFormat('d M Y') : __('Beginning'), 'to' => $to ? $to->translatedFormat('d M Y') : now()->translatedFormat('d M Y')]),
	__('Phone')    => $customer->phone,
	__('Printed')  => now()->translatedFormat('d M Y, h:i A'),
	__('Address')  => $customer->address,
]])

		<table class="b-items">
			<thead><tr><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th class="b-num">{{ __('Debit') }}</th><th class="b-num">{{ __('Credit (ledger)') }}</th><th class="b-num">{{ __('Balance') }}</th></tr></thead>
			<tbody>
				<tr class="b-strong"><td colspan="4">{{ __('Opening balance') }}</td><td class="b-num">{{ $m($s['opening']) }}</td></tr>
				@foreach($s['rows'] as $r)
				@php $e = $r['entry']; @endphp
				<tr>
					<td>{{ $e->entry_date->translatedFormat('d M Y') }}<span class="b-small" style="display: block">{{ $e->entry_date->format('h:i A') }}</span></td>
					<td>{{ $e->typeLabel() }}
						@if($e->receipt_no)<span class="b-small" style="display: block">{{ $e->receipt_no }} &middot; {{ $e->methodLabel() }}</span>@endif
						@if($e->note)<span class="b-small" style="display: block">{{ \App\Support\Language::note($e->note) }}</span>@endif
					</td>
					<td class="b-num">{{ $r['debit'] > 0 ? $m($r['debit']) : '' }}</td>
					<td class="b-num">{{ $r['credit'] > 0 ? $m($r['credit']) : '' }}</td>
					<td class="b-num">{{ $m($r['balance']) }}</td>
				</tr>
				@endforeach
			</tbody>
		</table>

		<div class="b-side">
			<div class="b-row"><span>{{ __('Opening balance') }}</span><span>{{ $m($s['opening']) }}</span></div>
			<div class="b-row"><span>{{ __('Total debit') }}</span><span>+ {{ $m($s['debit_total']) }}</span></div>
			<div class="b-row"><span>{{ __('Total credit') }}</span><span>- {{ $m($s['credit_total']) }}</span></div>
			<div class="b-row b-total"><span>{{ $s['closing'] < 0 ? __('ADVANCE') : __('BALANCE') }}</span><span>{{ $symbol }} {{ $m($s['closing']) }}</span></div>
		</div>

		<p class="b-small">{{ __('Balance above zero = the customer owes the shop. Below zero = advance held by the shop.') }}</p>
	</div>

	@if(request()->boolean('autoprint'))
	<script>window.addEventListener('load', function () { window.print(); });</script>
	@endif
</body>
</html>
