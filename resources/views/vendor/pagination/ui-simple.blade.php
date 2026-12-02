@if ($paginator->hasPages())
    <nav class="ui-pager" role="navigation" aria-label="{{ __('kit.pagination') }}">
        @if ($paginator->onFirstPage())
            <span class="ui-page is-disabled"><i class="fa-solid fa-chevron-left ui-chev" aria-hidden="true"></i></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('kit.prev') }}"><i class="fa-solid fa-chevron-left ui-chev" aria-hidden="true"></i></a>
        @endif
        <span class="ui-page is-current">{{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('kit.next') }}"><i class="fa-solid fa-chevron-right ui-chev" aria-hidden="true"></i></a>
        @else
            <span class="ui-page is-disabled"><i class="fa-solid fa-chevron-right ui-chev" aria-hidden="true"></i></span>
        @endif
    </nav>
@endif
