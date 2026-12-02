{{-- Previous / "Page x of y" / Next. Renders nothing for a single page or a plain (non-paginated) collection. --}}
@props(['paginator'])
@if($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $paginator->hasPages())
    <nav class="pager no-print" aria-label="Pagination">
        @if($paginator->onFirstPage())
            <span class="btn btn-ghost" aria-disabled="true"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>{{ __('ui.gp_prev') }}</span>
        @else
            <a class="btn btn-ghost" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>{{ __('ui.gp_prev') }}</a>
        @endif
        <span class="pager-info">{{ __('ui.gp_page_of', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if($paginator->hasMorePages())
            <a class="btn btn-ghost" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('ui.gp_next') }}<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        @else
            <span class="btn btn-ghost" aria-disabled="true">{{ __('ui.gp_next') }}<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span>
        @endif
    </nav>
@endif
