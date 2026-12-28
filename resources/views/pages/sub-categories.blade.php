@extends('layouts.app')

@section('title', 'Sub Categories')

@section('content')
<div class="page-wrapper"><div class="content">
	@include('partials.flash')

	<div class="page-header">
		<div class="page-title">
			<h4>Sub Categories</h4>
			<h6>A second level under a category, for example Food / Rice</h6>
		</div>
		<div class="page-btn"><a href="{{ route('category-list') }}" class="btn btn-outline-secondary">Categories</a></div>
	</div>

	<div class="card"><div class="card-body">
		<h5 class="mb-3">{{ $editing ? 'Edit sub category' : 'New sub category' }}</h5>
		@if($categories->isEmpty())
		<p class="text-muted mb-0">Add a category first, then its sub categories. <a href="{{ route('category-list') }}">Open Categories</a></p>
		@else
		<form method="POST" action="{{ $editing ? route('sub-categories.update', $editing) : route('sub-categories.store') }}">
			@csrf
			@if($editing) @method('PUT') @endif
			<div class="row g-3 align-items-end">
				<div class="col-md-4">
					<label class="form-label" for="sc-category">Category <span class="text-danger">*</span></label>
					<select name="category_id" id="sc-category" class="form-select" required>
						<option value="">Choose category</option>
						@foreach($categories as $c)
						<option value="{{ $c->id }}" @selected((int) old('category_id', $editing?->category_id ?? $category) === $c->id)>{{ $c->name }}{{ $c->is_active ? '' : ' (off)' }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-4">
					<label class="form-label" for="sc-name">Sub category name <span class="text-danger">*</span></label>
					<input type="text" name="name" id="sc-name" class="form-control" maxlength="255" required placeholder="e.g. Rice" value="{{ old('name', $editing?->name) }}" @if($category || $editing) autofocus @endif>
				</div>
				<div class="col-md-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
					<label class="form-check mb-0 text-nowrap"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($errors->any() ? old('is_active') : ($editing?->is_active ?? true))> <span class="form-check-label">Switched on</span></label>
					<div class="text-nowrap">
						@if($editing)<a href="{{ route('sub-categories', array_filter(['category' => $category])) }}" class="btn btn-outline-secondary me-1">Cancel</a>@endif
						<button class="btn btn-primary">{{ $editing ? 'Save' : 'Add' }}</button>
					</div>
				</div>
			</div>
			<small class="text-muted d-block mt-2">A sub category that is switched off is hidden from the POS buttons and from new products.</small>
		</form>
		@endif
	</div></div>

	<div class="card"><div class="card-body">
		<form method="GET" class="row g-2 mb-3">
			<div class="col-md-4">
				<select name="category" class="form-select" aria-label="Show category" onchange="this.form.submit()">
					<option value="">All categories</option>
					@foreach($categories as $c)<option value="{{ $c->id }}" @selected($category === $c->id)>{{ $c->name }}</option>@endforeach
				</select>
			</div>
		</form>
		<div class="table-responsive"><table class="table mb-0">
			<thead><tr><th>Sub category</th><th>Category</th><th class="text-end">Products</th><th>Status</th><th></th></tr></thead>
			<tbody>
			@forelse($list as $s)
				<tr>
					<td>{{ $s->name }}</td>
					<td>{{ $s->category->name }}</td>
					<td class="text-end">{{ $s->products_count }}</td>
					<td>@if($s->is_active)<span class="badge badge-linesuccess">On</span>@else<span class="badge badge-linedanger">Off</span>@endif</td>
					<td class="text-end text-nowrap">
						<a href="{{ route('sub-categories', array_filter(['category' => $category, 'edit' => $s->id])) }}" class="btn btn-sm btn-outline-primary">Edit</a>
						<form method="POST" action="{{ route('sub-categories.destroy', $s) }}" class="d-inline" data-confirm="Delete {{ $s->name }}?">@csrf @method('DELETE')
							<button class="btn btn-sm btn-outline-danger">Delete</button></form>
					</td>
				</tr>
			@empty
				<tr><td colspan="5" class="text-center text-muted py-4">{{ $category ? 'This category has no sub categories yet.' : 'No sub categories yet.' }}</td></tr>
			@endforelse
			</tbody>
		</table></div>
	</div></div>
</div></div>
@endsection
