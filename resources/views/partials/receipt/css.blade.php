{{-- Paper size, font and spacing of every printed receipt. Needs $size ('a4' or anything else = this PC's thermal paper). --}}
@php
	$printer = \App\Support\PrinterSettings::all();
	$design  = $design ?? \App\Models\ShopSetting::current()->receiptDesign();
	$paper   = ($size ?? '') === 'a4' ? 'a4' : ($printer['paper'] === 'a4' ? '80mm' : $printer['paper']);
	$fontPx  = ['small' => 11, 'normal' => 12, 'large' => 14][$design['font_size']] + ($paper === 'a4' ? 2 : 0) - ($paper === '58mm' ? 1 : 0);
@endphp
		.receipt { background: #fff; margin: 12px auto; padding: {{ $paper === 'a4' ? '0' : '2mm 3mm' }}; line-height: 1.4;
			width: {{ \App\Support\PrinterSettings::width($paper) + ($paper === 'a4' ? 0 : 6) }}mm; font-size: {{ $fontPx }}px;
			font-family: {!! $design['font'] === 'sans' ? 'Arial, Helvetica, sans-serif' : "'Courier New', monospace" !!}; }
		@if($paper === 'a4')
		@page { size: A4; margin: 10mm; }
		@else
		@page { size: {{ $paper === '58mm' ? '58mm' : '80mm' }} auto; margin: 0; }
		.receipt-feed { height: {{ $printer['feed'] * 1.4 }}em; }
		@endif
		.receipt .shop-name { font-size: {{ $fontPx + 4 }}px; font-weight: bold; }
		.receipt .header-text { font-style: italic; }
		.receipt .receipt-title { font-size: {{ $fontPx + 2 }}px; font-weight: bold; letter-spacing: 1px; margin-top: 4px; text-transform: uppercase; }
		.receipt .total-row td { font-size: {{ $fontPx + 2 }}px; }
		.receipt .barcode { margin-top: 6px; text-align: center; }
		.receipt .barcode svg { width: 100%; max-width: 60mm; height: 12mm; }
		.receipt .saved { border: 1px dashed #000; text-align: center; font-weight: bold; padding: 2px; margin-top: 6px; }
