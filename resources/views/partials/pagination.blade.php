{{-- Page numbers under a list, set as the default in AppServiceProvider: {{ $rows->links() }}
     With a page-size box: {{ $rows->links(data: ['sizes' => [25, 50, 100]]) }} (sent as ?per=). --}}
@if ($paginator->total() > 0 && ($paginator->hasPages() || ! empty($sizes)))
<nav class="pp-pages d-print-none" aria-label="{{ __('Pages') }}">
    @if (! empty($sizes))
        <select class="form-select form-select-sm" aria-label="{{ __('Rows per page') }}" onchange="location.href = this.value">
            @foreach ($sizes as $size)
                <option value="{{ request()->fullUrlWithQuery(['per' => $size, $paginator->getPageName() => null]) }}" @selected($paginator->perPage() === $size)>{{ $size }}</option>
            @endforeach
        </select>
    @endif
    <span class="pp-pages-info">{{ __(':first_item - :last_item of :total items', ['first_item' => number_format($paginator->firstItem() ?? 0), 'last_item' => number_format($paginator->lastItem() ?? 0), 'total' => number_format($paginator->total())]) }}</span>
    @if ($paginator->hasPages())
    <ul class="pagination">
        <li class="page-item {{ $paginator->onFirstPage() ? 'disabled' : '' }}">
            @if ($paginator->onFirstPage())<span class="page-link" aria-hidden="true">&lsaquo;</span>
            @else<a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('Previous page') }}">&lsaquo;</a>@endif
        </li>
        @foreach ($elements as $element)
            @if (is_string($element))
                <li class="page-item disabled"><span class="page-link pp-gap">{{ $element }}</span></li>
            @else
                @foreach ($element as $page => $url)
                    <li class="page-item {{ $page === $paginator->currentPage() ? 'active' : '' }}">
                        @if ($page === $paginator->currentPage())<span class="page-link" aria-current="page">{{ $page }}</span>
                        @else<a class="page-link" href="{{ $url }}">{{ $page }}</a>@endif
                    </li>
                @endforeach
            @endif
        @endforeach
        <li class="page-item {{ $paginator->hasMorePages() ? '' : 'disabled' }}">
            @if ($paginator->hasMorePages())<a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('Next page') }}">&rsaquo;</a>
            @else<span class="page-link" aria-hidden="true">&rsaquo;</span>@endif
        </li>
    </ul>
    @endif
</nav>
@endif
