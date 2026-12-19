@extends('layouts.app')

@section('title', 'Receipt Design')

@push('styles')
<style>
	#rd-preview { width: 100%; height: 760px; border: 1px solid #e5e7eb; border-radius: 10px; background: #f3f4f6; }
</style>
@endpush

@section('content')
@php $d = $design; @endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
		</div>
		@endif
		@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

		<div class="page-header">
			<div class="page-title">
				<h4>Receipt Design</h4>
				<h6>What the printed bill shows. The same design is used on every PC of the shop.</h6>
			</div>
		</div>

		<div class="row">
			<div class="col-lg-6">
				<div class="card"><div class="card-body">
					<form method="POST" action="{{ route('receipt-design.update') }}" id="rd-form">
						@csrf
						@method('PUT')
						<div class="row g-3">
							<div class="col-sm-6">
								<label class="form-label">Line under the shop name</label>
								<input type="text" name="header_text" maxlength="100" class="form-control" value="{{ old('header_text', $d['header_text']) }}" placeholder="e.g. Wholesale & Retail">
							</div>
							<div class="col-sm-6">
								<label class="form-label">Receipt title</label>
								<input type="text" name="title" maxlength="40" class="form-control" value="{{ old('title', $d['title']) }}" placeholder="e.g. Cash Memo">
							</div>
							<div class="col-sm-6">
								<label class="form-label">Text size</label>
								<select name="font_size" class="form-select">
									@foreach(['small' => 'Small (more fits)', 'normal' => 'Normal', 'large' => 'Large (easy to read)'] as $k => $label)
									<option value="{{ $k }}" @selected(old('font_size', $d['font_size']) === $k)>{{ $label }}</option>
									@endforeach
								</select>
							</div>
							<div class="col-sm-6">
								<label class="form-label">Letters</label>
								<select name="font" class="form-select">
									<option value="mono" @selected(old('font', $d['font']) === 'mono')>Typewriter (best on thermal)</option>
									<option value="sans" @selected(old('font', $d['font']) === 'sans')>Normal (Arial)</option>
								</select>
							</div>
							<div class="col-12">
								<label class="form-label">Show on the receipt</label>
								<div class="row">
									@foreach(\App\Models\ShopSetting::RECEIPT_SWITCHES as $k => $label)
									<div class="col-sm-6">
										<div class="form-check">
											<input type="hidden" name="{{ $k }}" value="0">
											<input class="form-check-input" type="checkbox" name="{{ $k }}" value="1" id="rd-{{ $k }}" @checked($d[$k])>
											<label class="form-check-label" for="rd-{{ $k }}">{{ $label }}</label>
										</div>
									</div>
									@endforeach
								</div>
								<small class="text-muted">Shop name, logo, address and phone are changed on <a href="{{ route('company-settings') }}">Company Settings</a>.</small>
							</div>
							<div class="col-12">
								<label class="form-label">Message at the bottom</label>
								<textarea name="receipt_footer" rows="3" maxlength="500" class="form-control" placeholder="e.g. Thank you! Goods once sold can be exchanged within 7 days.">{{ old('receipt_footer', $shop->receipt_footer) }}</textarea>
							</div>
						</div>
						<div class="mt-3 d-flex gap-2">
							<button type="submit" class="btn btn-primary">Save design</button>
							<a href="{{ route('printer-settings') }}" class="btn btn-light">Printer settings</a>
						</div>
					</form>
				</div></div>
			</div>
			<div class="col-lg-6">
				<div class="card"><div class="card-body">
					<div class="d-flex justify-content-between align-items-center mb-2">
						<h5 class="mb-0">Preview <small class="text-muted">(your last sale)</small></h5>
						<select id="rd-size" class="form-select form-select-sm w-auto">
							<option value="80mm">Receipt paper</option>
							<option value="a4">A4</option>
						</select>
					</div>
					<iframe id="rd-preview" title="Receipt preview"></iframe>
				</div></div>
			</div>
		</div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const form = document.getElementById('rd-form');
	const frame = document.getElementById('rd-preview');
	const size = document.getElementById('rd-size');
	const BASE = @json(route('receipt-design.preview'));
	let timer;

	function refresh() {
		const params = new URLSearchParams();
		new FormData(form).forEach((v, k) => { if (k !== '_token' && k !== '_method') params.set(k, v); });
		params.set('size', size.value);
		frame.src = BASE + '?' + params.toString();
	}
	form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refresh, 300); });
	form.addEventListener('change', refresh);
	size.addEventListener('change', refresh);
	refresh();
})();
</script>
@endpush
