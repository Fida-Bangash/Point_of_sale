@extends('layouts.app')

@section('title', 'Printer')

@section('content')
@php $s = $settings; @endphp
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
				<h4>Printer</h4>
				<h6>The receipt printer of THIS PC (every PC sets its own)</h6>
			</div>
		</div>

		<div class="row">
			<div class="col-lg-7">
				<div class="card"><div class="card-body">
					<form method="POST" action="{{ route('printer-settings.update') }}">
						@csrf
						@method('PUT')
						<div class="row g-3">
							<div class="col-12">
								<label class="form-label">Printer</label>
								@if($native)
								<select name="printer" class="form-select">
									<option value="">Windows default printer</option>
									@foreach($printers as $p)
									<option value="{{ $p['name'] }}" @selected($s['printer'] === $p['name'])>{{ $p['label'] }}</option>
									@endforeach
									@if($s['printer'] !== '' && ! collect($printers)->contains('name', $s['printer']))
									<option value="{{ $s['printer'] }}" selected>{{ $s['printer'] }} (not found now)</option>
									@endif
								</select>
								@if(! $printers)<small class="text-danger">No printer found. Install the printer's driver in Windows first, then open this page again.</small>@endif
								@else
								<input type="text" name="printer" class="form-control" value="{{ $s['printer'] }}" placeholder="Windows default printer">
								<small class="text-muted">The list of printers shows in the desktop app. In a browser the print window lets you choose.</small>
								@endif
							</div>
							<div class="col-sm-6">
								<label class="form-label">Paper</label>
								<select name="paper" class="form-select">
									@foreach(\App\Support\PrinterSettings::PAPERS as $k => $label)
									<option value="{{ $k }}" @selected($s['paper'] === $k)>{{ $label }}</option>
									@endforeach
								</select>
							</div>
							<div class="col-sm-3">
								<label class="form-label">Copies</label>
								<select name="copies" class="form-select">
									@foreach([1, 2, 3] as $n)<option value="{{ $n }}" @selected($s['copies'] === $n)>{{ $n }}</option>@endforeach
								</select>
							</div>
							<div class="col-sm-3">
								<label class="form-label">Blank lines at end</label>
								<input type="number" name="feed" min="0" max="10" class="form-control" value="{{ $s['feed'] }}">
							</div>
							<div class="col-12">
								<label class="form-label">After a sale</label>
								@foreach(\App\Support\PrinterSettings::AUTO as $k => $label)
								<div class="form-check">
									<input class="form-check-input" type="radio" name="auto_print" id="ap-{{ $k }}" value="{{ $k }}" @checked($s['auto_print'] === $k)>
									<label class="form-check-label" for="ap-{{ $k }}">{{ $label }}</label>
								</div>
								@endforeach
								@if(! $native && $s['auto_print'] === 'silent')
								<small class="text-warning d-block">This is a browser: the print window opens instead.</small>
								@endif
							</div>
						</div>
						<div class="mt-3 d-flex gap-2">
							<button type="submit" class="btn btn-primary">Save</button>
						</div>
					</form>
					<form method="POST" action="{{ route('printer.test') }}" class="mt-2">
						@csrf
						<button type="submit" class="btn btn-outline-primary">Print a test page</button>
						<a href="{{ route('receipt-design') }}" class="btn btn-light">Receipt design</a>
					</form>
				</div></div>
			</div>
			<div class="col-lg-5">
				<div class="card"><div class="card-body">
					<h5>Setting up a thermal printer</h5>
					<ol class="small mb-0 ps-3" style="list-style: decimal">
						<li>Connect the printer (USB) and switch it on.</li>
						<li>Install its Windows driver (from the CD or the maker's website) and print a Windows test page once.</li>
						<li>In Windows printer preferences set the paper to 80 mm (or 58 mm) and the margins to 0 if offered.</li>
						<li>Here choose the printer and the paper, then press <b>Print a test page</b>.</li>
						<li>If the right side is cut off, choose 58 mm. If the cutter cuts the footer, add more blank lines.</li>
						<li>Choose <b>Print straight to the printer</b> so every sale prints without a window.</li>
					</ol>
				</div></div>
			</div>
		</div>
	</div>
</div>
@endsection
