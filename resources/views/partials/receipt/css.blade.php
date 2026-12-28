{{-- The one layout of every bill the shop prints: shop, bill details, items, total, footer.
     Black on white with thin lines, so it is clear on thermal paper too.
     Needs $size ('a4' or anything else = this PC's thermal paper). --}}
@php
	$printer = \App\Support\PrinterSettings::all();
	$design  = $design ?? \App\Models\ShopSetting::current()->receiptDesign();
	$paper   = ($size ?? '') === 'a4' ? 'a4' : ($printer['paper'] === 'a4' ? '80mm' : $printer['paper']);
	$fontPx  = ['small' => 11, 'normal' => 12, 'large' => 14][$design['font_size']] + ($paper === 'a4' ? 2 : 0) - ($paper === '58mm' ? 1 : 0);
	$width   = \App\Support\PrinterSettings::width($paper);
@endphp
		.receipt, .receipt * { box-sizing: border-box; }
		.receipt { background: #fff; color: #000; margin: 16px auto; line-height: 1.45; font-size: {{ $fontPx }}px;
			width: {{ $paper === 'a4' ? 210 : $width + 6 }}mm; padding: {{ $paper === 'a4' ? '10mm' : '3mm' }};
			font-family: {!! $design['font'] === 'sans' ? 'Arial, Helvetica, sans-serif' : "'Courier New', monospace" !!}; }
		@if($paper === 'a4')
		@page { size: A4; margin: 10mm; }
		@else
		@page { size: {{ $paper === '58mm' ? '58mm' : '80mm' }} auto; margin: 0; }
		.receipt-feed { height: {{ $printer['feed'] * 1.4 }}em; }
		@endif

		/* 1. Shop */
		.receipt .b-head { text-align: center; padding-bottom: 8px; }
		.receipt .logo { display: block; max-height: 60px; max-width: 60%; margin: 0 auto 6px; }
		.receipt .shop-name { font-size: {{ $fontPx + ($paper === 'a4' ? 8 : 5) }}px; font-weight: bold; line-height: 1.25; }
		.receipt .receipt-title { font-weight: bold; letter-spacing: .5px; text-transform: uppercase; margin-top: 6px; }

		/* 2. Bill details, and every other "label ... value" line */
		.receipt .b-block { border-top: 1px solid #000; padding: 6px 0; }
		.receipt .b-row { display: flex; justify-content: space-between; gap: 10px; padding: 1px 0; }
		.receipt .b-row > :last-child { text-align: right; overflow-wrap: break-word; }
		.receipt .b-details .b-row > :last-child { overflow-wrap: anywhere; }
		.receipt .b-row > :first-child { flex: 0 1 auto; }
		.receipt .b-details .b-row > :first-child { flex: none; }
		.receipt .b-strong { font-weight: bold; }
		.receipt .b-small { font-size: {{ $fontPx - 1 }}px; }
		.receipt .b-center { text-align: center; }

		/* 3. Items */
		.receipt table.b-items { width: 100%; border-collapse: collapse; border-top: 1px solid #000; margin: 0; }
		.receipt .b-items th, .receipt .b-items td { padding: 4px 0; text-align: left; vertical-align: top; color: #000; background: none; font-size: inherit; border: 0; }
		.receipt .b-items th { font-weight: bold; border-bottom: 1px solid #000; }
		.receipt .b-items tbody tr:first-child td { padding-top: 6px; }
		.receipt .b-items tbody tr:last-child td { padding-bottom: 6px; }
		.receipt .b-items .b-num { text-align: right; white-space: nowrap; padding-left: 8px; }
		.receipt .b-items .b-name { overflow-wrap: anywhere; }
		.receipt .b-items tr.b-first td { padding-bottom: 0; break-after: avoid; }
		.receipt .b-items tr.b-second td { padding-top: 0; }
		.receipt .b-items tr.b-second td:first-child { width: 100%; }
		.receipt .b-items tr { break-inside: avoid; }
		.receipt .b-section { border-top: 1px solid #000; padding: 6px 0 4px; font-weight: bold; }

		/* 4. Total */
		.receipt .b-total { font-size: {{ $fontPx + 4 }}px; font-weight: bold; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 5px 0; margin: 5px 0; }
		.receipt .b-total > :first-child { flex: 0 1 auto; max-width: none; }
		.receipt .b-total { flex-wrap: wrap; column-gap: 8px; }
		.receipt .b-total > :last-child { white-space: nowrap; margin-left: auto; }
		.receipt .b-block > .b-total:first-child, .receipt .b-side > .b-total:first-child { border-top: 0; margin-top: 0; }

		/* 5. Footer */
		.receipt .b-foot { border-top: 1px solid #000; padding-top: 8px; text-align: center; }
		.receipt .barcode { margin-top: 10px; text-align: center; font-size: {{ $fontPx - 1 }}px; }
		.receipt .barcode svg { width: 100%; max-width: 60mm; height: 12mm; }
		.receipt .b-sign { display: flex; justify-content: space-between; gap: 24px; padding-top: {{ $paper === 'a4' ? 60 : 36 }}px; }
		.receipt .b-sign span { flex: 1; max-width: {{ $paper === 'a4' ? '60mm' : 'none' }}; border-top: 1px solid #000; padding-top: 4px; text-align: center; }
		.receipt .cancelled { border: 2px solid #000; text-align: center; font-weight: bold; font-size: {{ $fontPx + 3 }}px; padding: 4px; margin-bottom: 8px; }

		@if($paper === 'a4')
		.receipt .b-head { display: flex; justify-content: space-between; gap: 24px; text-align: left; padding-bottom: 14px; }
		.receipt .logo { margin: 0 0 8px; max-width: 220px; }
		.receipt .receipt-title { font-size: {{ $fontPx + 6 }}px; margin: 0; text-align: right; }
		.receipt .b-details { display: grid; grid-template-columns: 1fr 1fr; column-gap: 40px; padding: 10px 0; }
		.receipt .b-details .b-row { justify-content: flex-start; }
		.receipt .b-details .b-row > :first-child { width: 120px; }
		.receipt .b-details .b-row > :last-child { text-align: left; font-weight: bold; }
		.receipt .b-block:not(.b-side):has(+ .b-side) { border-bottom: 1px solid #000; }
		.receipt .b-block:not(.b-side) + .b-side { border-top: 0; }
		.receipt .b-items th, .receipt .b-items td { padding: 7px 0; }
		.receipt .b-items tr > :not(.b-num):not(:last-child) { padding-right: 14px; }
		.receipt .b-items .b-num { padding-left: 16px; }
		.receipt .b-items tbody tr + tr td { border-top: 1px solid #ddd; }
		.receipt .b-items + .b-block, .receipt .b-side { border-top: 1px solid #000; }
		.receipt .b-side { margin-left: auto; width: 82mm; padding: 8px 0; }
		.receipt .b-items + .b-side { border-top: 0; }
		.receipt .b-items { border-bottom: 1px solid #000; }
		.receipt .b-foot { margin-top: 14px; }
		@endif

		@media print {
			.receipt { margin: 0; @if($paper === 'a4') width: auto; padding: 0; @endif }
		}
