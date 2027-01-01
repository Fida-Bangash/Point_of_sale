@extends('layouts.app')

@section('title', __('Import Products'))

@push('styles')
<style>
	.im-stat { padding: 14px 18px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.im-stat h3 { margin: 0; font-size: 22px; font-weight: 700; }
	.im-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.im-badge { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
	.im-badge.new { background: #e7f6ec; color: #067647; }
	.im-badge.update { background: #e8f1fd; color: #175cd3; }
	.im-badge.same { background: #f3f4f6; color: #6b7280; }
	.im-badge.error { background: #fde8e8; color: #b42318; }
	.im-sub { display: block; font-size: 12px; color: #6b7280; }
	.im-err { display: block; font-size: 12px; color: #b42318; }
	tr.im-row-error { background: #fff8f8; }
	.im-help { list-style: disc; padding-left: 20px; }
	.im-help li { list-style: disc; margin-bottom: 4px; }
</style>
@endpush

@section('content')
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Import Products') }}</h4>
				<h6>{{ __('Add or update many products from an Excel or CSV sheet') }}</h6>
			</div>
			<div class="page-btn">
				<a href="{{ route('products.import.template') }}" class="btn btn-outline-primary">{{ __('Download template') }}</a>
			</div>
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Products are imported on the office PC.') }}</div>
		@endif

		@if(! $checked)
		<div class="card"><div class="card-body">
			@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
			<form method="POST" action="{{ route('products.import.upload') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
				@csrf
				<div class="col-md-8">
					<label class="form-label">{{ __('Excel (.xlsx) or CSV file') }}</label>
					<input type="file" name="file" class="form-control" accept=".xlsx,.csv,text/csv" required @disabled($counterPc)>
				</div>
				<div class="col-md-4">
					<button type="submit" class="btn btn-primary w-100" @disabled($counterPc)>{{ __('Check the file') }}</button>
				</div>
			</form>
			<hr>
			<h6>{{ __('How the sheet should look') }}</h6>
			<ul class="mb-0 im-help">
				<li>{!! __('The <strong>first row</strong> has the headings: <code>Name, SKU, Barcode, Category, Sub Category, Brand, Unit, Purchase Price, Selling Price, Quantity, Alert Quantity, Active</code>. Only <strong>Name</strong> is a must; a new product also needs a <strong>Selling Price</strong>.') !!}</li>
				<li>{!! __('A product already in the shop (same SKU, barcode or name) is <strong>updated</strong>: its details and rates change, its <strong>stock does not</strong>. To change stock, use Stock Adjustment.') !!}</li>
				<li>{!! __('For a new product, <strong>Quantity</strong> is its opening stock.') !!}</li>
				<li>{{ __('Categories, sub categories, brands and units that do not exist yet are added. A row without a category goes to "General".') }}</li>
				<li>{{ __('Empty cells never wipe what is already saved.') }}</li>
				<li>{!! __('Nothing is saved until you look at the check and press <strong>Import</strong>.') !!}</li>
			</ul>
		</div></div>
		@else
		@php $c = $checked['counts']; @endphp
		<div class="row g-3 mb-3">
			<div class="col-md"><div class="im-stat"><h3 class="text-success">{{ $c['new'] }}</h3><p>{{ __('New products') }}</p></div></div>
			<div class="col-md"><div class="im-stat"><h3 class="text-primary">{{ $c['update'] }}</h3><p>{{ __('Will be updated') }}</p></div></div>
			<div class="col-md"><div class="im-stat"><h3 class="text-muted">{{ $c['same'] }}</h3><p>{{ __('Already the same') }}</p></div></div>
			<div class="col-md"><div class="im-stat"><h3 class="text-danger">{{ $c['error'] }}</h3><p>{{ __('With mistakes (skipped)') }}</p></div></div>
		</div>

		<div class="card"><div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
			<span>{!! __('File: <strong>:file_name</strong>.', ['file_name' => e($fileName)]) !!}
				@if($c['error'] > 0) {{ __('Rows with mistakes are skipped: fix them in the sheet and upload again, or import the rest now.') }}@endif
			</span>
			<div class="d-flex gap-2">
				<form method="POST" action="{{ route('products.import.cancel') }}">@csrf<button type="submit" class="btn btn-outline-secondary">{{ __('Upload another file') }}</button></form>
				@if($c['new'] + $c['update'] > 0)
				<form method="POST" action="{{ route('products.import.apply') }}">@csrf
					<button type="submit" class="btn btn-primary">{{ $c['new'] + $c['update'] === 1 ? __('Import :value product', ['value' => $c['new'] + $c['update']]) : __('Import :value products', ['value' => $c['new'] + $c['update']]) }}</button>
				</form>
				@endif
			</div>
		</div></div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Line') }}</th><th>{{ __('Name') }}</th><th>{{ __('Category / unit') }}</th><th class="text-end">{{ __('Purchase') }}</th><th class="text-end">{{ __('Selling') }}</th><th class="text-end">{{ __('Qty') }}</th><th>{{ __('What happens') }}</th></tr></thead>
				<tbody>
				@foreach($checked['rows'] as $r)
					@php $v = $r['values']; @endphp
					<tr class="{{ $r['action'] === 'error' ? 'im-row-error' : '' }}">
						<td>{{ $r['line'] }}</td>
						<td>{{ $v['name'] ?: '-' }}@if(($v['sku'] ?? '') !== '' || ($v['barcode'] ?? '') !== '')<span class="im-sub">{{ trim(($v['sku'] ?? '') . ' ' . ($v['barcode'] ?? '')) }}</span>@endif</td>
						<td>{{ ($v['category'] ?? '') ?: '-' }}@if(($v['subcategory'] ?? '') !== '') / {{ $v['subcategory'] }}@endif / {{ ($v['unit'] ?? '') ?: '-' }}</td>
						<td class="text-end">{{ ($v['purchase_price'] ?? '') ?: '-' }}</td>
						<td class="text-end">{{ ($v['selling_price'] ?? '') ?: '-' }}</td>
						<td class="text-end">{{ ($v['quantity'] ?? '') ?: '-' }}</td>
						<td>
							<span class="im-badge {{ $r['action'] }}">{{ ['new' => __('New'), 'update' => __('Update'), 'same' => __('No change'), 'error' => __('Skipped')][$r['action']] }}</span>
							@foreach($r['errors'] as $e)<span class="im-err">{{ $e }}</span>@endforeach
							@if($r['action'] === 'update')
								@foreach($r['changes'] as $ch)<span class="im-sub">{{ $ch }}</span>@endforeach
								@if(($v['quantity'] ?? '') !== '')<span class="im-sub">{{ __('Stock not changed (use Stock Adjustment)') }}</span>@endif
							@endif
						</td>
					</tr>
				@endforeach
				</tbody>
			</table></div>
		</div></div>
		@endif

	</div>
</div>
@endsection
