@php $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Printer test</title>
	<style>
@include('partials.receipt.page-css')
		.ruler { display: flex; justify-content: space-between; border: 1px solid #000; padding: 2px; }
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="toolbar">
		@include('partials.back', ['toolbar' => true]) <button type="button" onclick="posPrint()">Print</button>
		<a href="{{ route('printer-settings') }}">Back to printer settings</a>
	</div>

	<div class="receipt">
@include('partials.receipt.header', ['title' => 'PRINTER TEST'])
		<div class="ruler"><span>|&lt;- left</span><span>right -&gt;|</span></div>
		<p>If both arrows are on the paper and nothing is cut off, the paper size is right.</p>
		<div class="b-row b-total"><span>TOTAL</span><span>{{ $shop->money(1234) }}</span></div>
		<div>Paper: {{ \App\Support\PrinterSettings::PAPERS[$settings['paper']] }}</div>
		<div>Printer: {{ $settings['printer'] ?: 'Windows default printer' }}</div>
		<div>Printed: {{ now()->format('d M Y, h:i A') }}</div>
		<div class="barcode">{!! \App\Support\Barcode::code128Svg('TEST-12345') !!}<div>TEST-12345</div></div>
	</div>

@include('partials.receipt.print')
</body>
</html>
