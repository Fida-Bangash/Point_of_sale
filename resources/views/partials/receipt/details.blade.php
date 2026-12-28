{{-- Bill details. $rows: label => value; empty values are left out. --}}
		<div class="b-block b-details">
			@foreach($rows as $label => $value)
			@continue($value === null || $value === '')
			<div class="b-row"><span>{{ $label }}</span><span>{{ $value }}</span></div>
			@endforeach
		</div>
