<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ $quotation->quotation_no }}</title>
	<style>
		@page { size: A4; margin: 15mm; }
		* { box-sizing: border-box; }
		body { font-family: Arial, Helvetica, sans-serif; font-size: 13px; color: #222; margin: 0; padding: 20px; }
		.sheet { max-width: 800px; margin: 0 auto; }
		.head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #222; padding-bottom: 12px; }
		.head img { max-height: 60px; margin-bottom: 6px; }
		h1 { font-size: 26px; margin: 0; letter-spacing: 2px; text-align: right; }
		.muted { color: #666; }
		.meta { display: flex; justify-content: space-between; margin: 16px 0; }
		table { width: 100%; border-collapse: collapse; }
		th, td { padding: 8px; border-bottom: 1px solid #ddd; text-align: left; }
		th { background: #f3f3f3; }
		.num { text-align: right; }
		.totals { width: 280px; margin: 14px 0 0 auto; }
		.totals td { border: 0; padding: 4px 8px; }
		.totals tr.grand td { border-top: 2px solid #222; font-weight: bold; font-size: 15px; }
		.terms { margin-top: 24px; font-size: 12px; }
		.sign { display: flex; justify-content: space-between; margin-top: 60px; }
		.sign div { width: 200px; border-top: 1px solid #222; text-align: center; padding-top: 4px; }
		.no-print { text-align: center; margin-bottom: 16px; }
		@media print { .no-print { display: none; } body { padding: 0; } }
	</style>
</head>
<body>
	<div class="no-print">
		<button type="button" onclick="window.print()">Print</button>
	</div>

	<div class="sheet">
		<div class="head">
			<div>
				@if($shop->logoUrl())<img src="{{ $shop->logoUrl() }}" alt="Logo"><br>@endif
				<strong style="font-size:18px">{{ $shop->shop_name }}</strong><br>
				@if($shop->fullAddress())<span class="muted">{{ $shop->fullAddress() }}</span><br>@endif
				@if($shop->phone)<span class="muted">Phone: {{ $shop->phone }}</span><br>@endif
				@if($shop->email)<span class="muted">{{ $shop->email }}</span><br>@endif
				@if($shop->tax_number)<span class="muted">Tax No: {{ $shop->tax_number }}</span>@endif
			</div>
			<div>
				<h1>QUOTATION</h1>
			</div>
		</div>

		<div class="meta">
			<div>
				<span class="muted">Prepared for</span><br>
				<strong>{{ $quotation->customer_name ?: 'Walk-in customer' }}</strong>
			</div>
			<div class="num">
				<span class="muted">Quotation No:</span> <strong>{{ $quotation->quotation_no }}</strong><br>
				<span class="muted">Date:</span> {{ $quotation->quoted_at?->format('d M Y') }}<br>
				<span class="muted">Valid until:</span> <strong>{{ $quotation->valid_until?->format('d M Y') ?? '-' }}</strong><br>
				@if($quotation->user)<span class="muted">Prepared by:</span> {{ $quotation->user->name }}@endif
			</div>
		</div>

		<table>
			<thead>
				<tr>
					<th style="width:40px">#</th>
					<th>Item</th>
					<th class="num">Rate</th>
					<th class="num">Qty</th>
					<th class="num">Amount</th>
				</tr>
			</thead>
			<tbody>
				@foreach($quotation->items as $i => $item)
				<tr>
					<td>{{ $i + 1 }}</td>
					<td>{{ $item->product_name }}</td>
					<td class="num">{{ $shop->money($item->unit_price) }}</td>
					<td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
					<td class="num">{{ $shop->money($item->line_total) }}</td>
				</tr>
				@endforeach
			</tbody>
		</table>

		<table class="totals">
			<tr><td>Subtotal</td><td class="num">{{ $shop->money($quotation->subtotal) }}</td></tr>
			@if((float) $quotation->discount > 0)
			<tr><td>Discount</td><td class="num">- {{ $shop->money($quotation->discount) }}</td></tr>
			@endif
			<tr class="grand"><td>Total</td><td class="num">{{ $shop->money($quotation->total) }}</td></tr>
		</table>

		<div class="terms">
			@if($quotation->note)<p><strong>Note:</strong> {{ $quotation->note }}</p>@endif
			<p class="muted">
				These rates are valid until {{ $quotation->valid_until?->format('d M Y') ?? 'further notice' }}
				and are subject to stock availability. This is a quotation, not a tax invoice.
			</p>
		</div>

		<div class="sign">
			<div>Authorised signature</div>
			<div>Customer acceptance</div>
		</div>
	</div>
</body>
</html>