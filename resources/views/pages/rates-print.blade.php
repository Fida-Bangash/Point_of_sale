@php $size = 'a4'; $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ __('Rate list - :shop_name', ['shop_name' => $shop->shop_name ?: __('Shop')]) }}</title>
	<style>
@include('partials.receipt.page-css')
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="toolbar">@include('partials.back', ['toolbar' => true]) <button type="button" onclick="window.print()">{{ __('Print') }}</button></div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => __('Rate list')])

@include('partials.receipt.details', ['rows' => ['Date' => now()->translatedFormat('l, d M Y'), 'Category' => $category]])

		<table class="b-items">
			<thead><tr><th style="width: 32px">#</th><th>{{ __('Product') }}</th><th>{{ __('Unit') }}</th><th class="b-num">{{ __('Rate (:currency_symbol)', ['currency_symbol' => $shop->currency_symbol ?: 'Rs']) }}</th></tr></thead>
			<tbody>
				@foreach($products as $p)
				<tr><td>{{ $loop->iteration }}</td><td>{{ $p->name }}</td><td>{{ $p->unit?->short_name }}</td><td class="b-num">{{ number_format((float) $p->selling_price, 2) }}</td></tr>
				@endforeach
			</tbody>
		</table>
	</div>
</body>
</html>
