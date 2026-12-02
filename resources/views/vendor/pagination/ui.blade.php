{{-- Default paginator view for the whole app (set in AppServiceProvider). Numbered pages with first/prev/next/last and gaps. --}}
@if ($paginator->hasPages())
    <nav class="ui-pager" role="navigation" aria-label="{{ __('kit.pagination') }}">
        @if ($paginator->onFirstPage())
            <span class="ui-page is-disabled" aria-disabled="true"><i class="fa-solid fa-chevron-left ui-chev" aria-hidden="true"></i></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('kit.prev') }}"><i class="fa-solid fa-chevron-left ui-chev" aria-hidden="true"></i></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="ui-page is-gap">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="ui-page is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" aria-label="{{ __('kit.go_to_page', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('kit.next') }}"><i class="fa-solid fa-chevron-right ui-chev" aria-hidden="true"></i></a>
        @else
            <span class="ui-page is-disabled" aria-disabled="true"><i class="fa-solid fa-chevron-right ui-chev" aria-hidden="true"></i></span>
        @endif
    </nav>
@endif
