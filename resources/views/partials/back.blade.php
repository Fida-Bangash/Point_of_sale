{{-- Back button. In the header (layouts/app loads the script), or with 'toolbar' => true on a print page without header. --}}
@if ($toolbar ?? false)
<button type="button" class="light" data-back data-back-close hidden>&larr; <span data-back-label>{{ __('Back') }}</span></button>
@include('partials.back-script')
@else
<li class="nav-item pp-back">
	<button type="button" data-back hidden title="{{ __('Back to the page before') }}"><i data-feather="arrow-left"></i><span>{{ __('Back') }}</span></button>
</li>
@endif
