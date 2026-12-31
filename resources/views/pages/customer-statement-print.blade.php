@php $size = 'a4'; $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Statement {{ $customer->name }}</title>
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
	<div class="toolbar">@include('partials.back', ['toolbar' => true]) <button type="button" onclick="window.print()">Print / Save as PDF</button></div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => 'CUSTOMER STATEMENT'])

@include('partials.receipt.details', ['rows' => [
	'Customer' => $customer->name,
	'Period'   => ($from ? $from->format('d M Y') : 'Beginning') . ' to ' . ($to ? $to->format('d M Y') : now()->format('d M Y')),
	'Phone'    => $customer->phone,
	'Printed'  => now()->format('d M Y, h:i A'),
	'Address'  => $customer->address,
]])

		<table class="b-items">
			<thead><tr><th>Date</th><th>Entry</th><th class="b-num">Debit</th><th class="b-num">Credit</th><th class="b-num">Balance</th></tr></thead>
			<tbody>
				<tr class="b-strong"><td colspan="4">Opening balance</td><td class="b-num">{{ $m($s['opening']) }}</td></tr>
				@foreach($s['rows'] as $r)
				@php $e = $r['entry']; @endphp
				<tr>
					<td>{{ $e->entry_date->format('d M Y') }}<span class="b-small" style="display: block">{{ $e->entry_date->format('h:i A') }}</span></td>
					<td>{{ $e->typeLabel() }}
						@if($e->receipt_no)<span class="b-small" style="display: block">{{ $e->receipt_no }} &middot; {{ $e->methodLabel() }}</span>@endif
						@if($e->note)<span class="b-small" style="display: block">{{ $e->note }}</span>@endif
					</td>
					<td class="b-num">{{ $r['debit'] > 0 ? $m($r['debit']) : '' }}</td>
					<td class="b-num">{{ $r['credit'] > 0 ? $m($r['credit']) : '' }}</td>
					<td class="b-num">{{ $m($r['balance']) }}</td>
				</tr>
				@endforeach
			</tbody>
		</table>

		<div class="b-side">
			<div class="b-row"><span>Opening balance</span><span>{{ $m($s['opening']) }}</span></div>
			<div class="b-row"><span>Total debit</span><span>+ {{ $m($s['debit_total']) }}</span></div>
			<div class="b-row"><span>Total credit</span><span>- {{ $m($s['credit_total']) }}</span></div>
			<div class="b-row b-total"><span>{{ $s['closing'] < 0 ? 'ADVANCE' : 'BALANCE' }}</span><span>{{ $symbol }} {{ $m($s['closing']) }}</span></div>
		</div>

		<p class="b-small">Balance above zero = the customer owes the shop. Below zero = advance held by the shop.</p>
	</div>

	@if(request()->boolean('autoprint'))
	<script>window.addEventListener('load', function () { window.print(); });</script>
	@endif
</body>
</html>
