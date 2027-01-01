<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
	<meta charset="utf-8">
	<title>{{ __('Labels') }}</title>
	@php
		[$w, $h] = match ($size) { '38x25' => [38, 25], '50x30' => [50, 30], default => [63.5, 33.9] };
		$symbol  = $shop->currency_symbol ?: 'Rs';
	@endphp
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
		.tools { padding: 12px 16px; background: #f3f4f6; border-bottom: 1px solid #ddd; font-size: 14px; }
		.tools button { padding: 6px 16px; font-size: 14px; cursor: pointer; margin-right: 12px; }
		.warn { color: #b42318; margin-top: 6px; }
		.label { width: {{ $w }}mm; height: {{ $h }}mm; padding: 1.2mm 1.5mm; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
		.label .nm { font-size: {{ $size === '38x25' ? '7.5pt' : '8.5pt' }}; line-height: 1.1; max-height: 2.3em; overflow: hidden; width: 100%; font-weight: 600; }
		.label .codes { display: flex; align-items: center; justify-content: center; gap: 1.5mm; width: 100%; flex: 1; min-height: 0; }
		.label .bc { flex: 1; height: 100%; max-height: {{ $size === '38x25' ? '10mm' : '13mm' }}; min-width: 0; }
		.label .bc svg { width: 100%; height: 100%; display: block; }
		.label .qr { height: 100%; max-height: {{ $size === '38x25' ? '14mm' : '18mm' }}; aspect-ratio: 1; }
		.label .qr svg { width: 100%; height: 100%; display: block; }
		.label .qr svg .dark { fill: #000; }
		.label .num { font-size: 6.5pt; letter-spacing: .5px; }
		.label .pr { font-size: {{ $size === '38x25' ? '9pt' : '10.5pt' }}; font-weight: 700; }

		@if($size === 'a4')
		.sheet { width: 210mm; padding: 12.9mm 7.25mm 0; display: grid; grid-template-columns: repeat(3, 63.5mm); grid-auto-rows: 33.9mm; column-gap: 2.5mm; }
		.sheet .label { border: 0.1mm dashed #ccc; }
		@media print { @page { size: A4; margin: 0; } .tools { display: none; } .sheet .label { border: 0; } .sheet { page-break-after: always; } }
		@else
		.sheet .label { page-break-after: always; break-after: page; }
		@media screen { .sheet { padding: 16px; display: flex; flex-wrap: wrap; gap: 8px; } .sheet .label { border: 1px dashed #bbb; } }
		@media print { @page { size: {{ $w }}mm {{ $h }}mm; margin: 0; } .tools { display: none; } }
		@endif
	</style>
    @include('partials.zoom')
</head>
<body>
	<div class="tools">
		@include('partials.back', ['toolbar' => true]) <button onclick="window.print()">{{ __('Print') }}</button>
		{{ count($labels) === 1 ? __('1 label') : __(':count labels', ['count' => count($labels)]) }} · {{ __(\App\Http\Controllers\LabelController::SIZES[$size]) }}
		@if($skipped)<div class="warn">{{ __('No barcode, so skipped: :skipped. Give them barcodes on the labels page.', ['skipped' => implode(', ', $skipped)]) }}</div>@endif
	</div>

	@foreach(collect($labels)->chunk($size === 'a4' ? 24 : 100000) as $page)
	<div class="sheet">
		@foreach($page as $l)
		<div class="label">
			@if($name)<div class="nm">{{ $l['product']->name }}</div>@endif
			<div class="codes">
				@if($l['barcode'])<div class="bc">{!! $l['barcode'] !!}</div>@endif
				@if($l['qr'])<div class="qr">{!! $l['qr'] !!}</div>@endif
			</div>
			@if($l['barcode'])<div class="num">{{ $l['product']->barcode }}</div>@endif
			@if($price)<div class="pr">{{ $symbol }} {{ number_format((float) $l['product']->selling_price, 2) }}</div>@endif
		</div>
		@endforeach
	</div>
	@endforeach
</body>
</html>
