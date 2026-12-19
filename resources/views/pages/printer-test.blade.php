@php $design = $shop->receiptDesign(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Printer test</title>
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; background: #f3f4f6; color: #000; }
		.toolbar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; font-family: Arial, sans-serif; }
		.toolbar a, .toolbar button { display: inline-block; margin: 0 4px; padding: 6px 12px; border: 1px solid #ff9f43; background: #ff9f43; color: #fff; border-radius: 4px; text-decoration: none; cursor: pointer; font-size: 13px; }
@include('partials.receipt.css')
		.center { text-align: center; }
		.logo { max-height: 60px; max-width: 100%; margin-bottom: 4px; }
		.line { border-top: 1px dashed #000; margin: 6px 0; }
		.ruler { display: flex; justify-content: space-between; border: 1px solid #000; padding: 2px; }
		.big { font-size: 22px; font-weight: bold; }
		@media print { body { background: #fff; } .toolbar { display: none; } .receipt { margin: 0; } }
	</style>
</head>
<body>
	<div class="toolbar">
		<button type="button" onclick="posPrint()">Print</button>
		<a href="{{ route('printer-settings') }}">Back to printer settings</a>
	</div>
	<div class="receipt">
@include('partials.receipt.header', ['title' => 'PRINTER TEST'])
		<div class="line"></div>
		<div class="ruler"><span>|&lt;- left</span><span>right -&gt;|</span></div>
		<p>If both arrows are on the paper and nothing is cut off, the paper size is right.</p>
		<div class="center big">Rs 1,234.00</div>
		<div class="line"></div>
		<div>Paper: {{ \App\Support\PrinterSettings::PAPERS[$settings['paper']] }}</div>
		<div>Printer: {{ $settings['printer'] ?: 'Windows default printer' }}</div>
		<div>Printed: {{ now()->format('d M Y, h:i A') }}</div>
		<div class="barcode">{!! \App\Support\Barcode::code128Svg('TEST-12345') !!}<div>TEST-12345</div></div>
	</div>
@include('partials.receipt.print')
</body>
</html>
