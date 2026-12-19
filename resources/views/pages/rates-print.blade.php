<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Rate list - {{ $shop->shop_name ?: 'Shop' }}</title>
	<style>
		body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; }
		h1 { font-size: 22px; margin: 0; }
		.meta { color: #555; margin: 4px 0 16px; font-size: 13px; }
		table { width: 100%; border-collapse: collapse; font-size: 15px; }
		th, td { border-bottom: 1px solid #ddd; padding: 7px 8px; text-align: left; }
		th { background: #f3f4f6; }
		td.r, th.r { text-align: right; }
		.btn { margin-bottom: 16px; padding: 8px 16px; font-size: 14px; cursor: pointer; }
		@media print { .btn { display: none; } body { margin: 8mm; } }
	</style>
</head>
<body>
	<button class="btn" onclick="window.print()">Print</button>
	<h1>{{ $shop->shop_name ?: 'Rate list' }} — Rate list</h1>
	<div class="meta">{{ now()->format('l, d M Y') }}@if($category) · {{ $category->name }}@endif</div>
	<table>
		<thead><tr><th>#</th><th>Product</th><th>Unit</th><th class="r">Rate ({{ $shop->currency_symbol ?: 'Rs' }})</th></tr></thead>
		<tbody>
		@foreach($products as $i => $p)
			<tr><td>{{ $i + 1 }}</td><td>{{ $p->name }}</td><td>{{ $p->unit?->short_name }}</td><td class="r">{{ number_format((float) $p->selling_price, 2) }}</td></tr>
		@endforeach
		</tbody>
	</table>
</body>
</html>
