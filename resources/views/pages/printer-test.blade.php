@php $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<title>{{ __('Printer test') }}</title>
	<style>
@include('partials.receipt.page-css')
		.ruler { display: flex; justify-content: space-between; border: 1px solid #000; padding: 2px; }
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">{{ __('Print') }}</button>
		<a href="{{ route('printer-settings') }}">{{ __('Back to printer settings') }}</a>
	</div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => __('PRINTER TEST')])
		<div class="ruler"><span>|&lt;- {{ __('left') }}</span><span>{{ __('right') }} -&gt;|</span></div>
		<p>{{ __('If both arrows are on the paper and nothing is cut off, the paper size is right.') }}</p>
		<div class="b-row b-total"><span>{{ __('TOTAL') }}</span><span>{{ $shop->money(1234) }}</span></div>
		<div>{{ __('Paper') }}: {{ __(\App\Support\PrinterSettings::PAPERS[$settings['paper']]) }}</div>
		<div>{{ __('Printer') }}: {{ $settings['printer'] ?: __('Windows default printer') }}</div>
		<div>{{ __('Printed') }}: {{ now()->translatedFormat('d M Y, h:i A') }}</div>
		<div class="barcode">{!! \App\Support\Barcode::code128Svg('TEST-12345') !!}<div>TEST-12345</div></div>
	</div>

@include('partials.receipt.print')
</body>
</html>
