{{--
    The one data-table every list page uses: card, optional Active|Trash tabs,
    search + filters, bulk-select bar, serial numbers, mobile cards, pagination.

        <x-ui.table :paginator="$items" search trash selectable
                    :bulk="route('fees.groups.bulk')" bulk-can="fees.masters.delete"
                    :title="__('ui.fee_groups')">
            <x-slot:filters>
                <x-form.select name="class_id" :options="$classes" :value="request('class_id')" placeholder="All classes" />
            </x-slot:filters>
            <x-slot:head><th>Name</th><th>Status</th><th class="col-actions">Actions</th></x-slot:head>

            @foreach($items as $item)
                <x-ui.tr :loop="$loop" :row="$item">
                    <td>{{ $item->name }}</td>
                    <td><x-ui.badge :status="$item->status" /></td>
                    <td class="ui-actions-cell">
                        <x-ui.row-actions :edit="route(...)" :delete="route(...)" :restore="route(...)" :force="route(...)"
                                          :trashed="$item->trashed()" :name="$item->name" />
                    </td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>

    Props
      paginator   LengthAwarePaginator (controller used ->paginate()->withQueryString())
      search      true | "placeholder"  – adds a GET search box (?q=)
      trash       true – shows Active | Trash tabs (?trashed=1). The controller must
                  use ->onlyTrashed() when request('trashed').
      selectable  true – adds a checkbox column + bulk bar. Needs `bulk` (POST url).
      serial      false to drop the "#" column.
      perPage     false to hide the rows-per-page picker.
    Slots: head (the <th> cells), filters (extra filter controls), toolbar (right-hand
    buttons), bulk (extra bulk buttons), default (the <tr> rows via <x-ui.tr>).
--}}
@props([
    'paginator' => null,
    'title' => null,
    'search' => false,
    'searchName' => 'q',
    'trash' => false,
    'selectable' => false,
    'bulk' => null,
    'bulkCan' => null,
    'bulkDeleteCan' => null,
    'bulkDelete' => true,
    'serial' => true,
    'perPage' => true,
    'empty' => null,
])
@php
    $isTrash = request()->boolean('trashed');
    $bulkId = 'bulk-'.substr(md5(uniqid('', true)), 0, 8);
    $isPaginated = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $isEmpty = $paginator ? $paginator->isEmpty() : trim((string) $slot) === '';
    $total = $isPaginated ? $paginator->total() : ($paginator ? $paginator->count() : null);
    // bulk-can: one permission, or a list of which holding ANY shows the bar (a bar can carry delete AND other actions).
    // bulk-delete-can: the permission the delete / restore / force buttons themselves need (none = always shown).
    $canBulk = $selectable && $bulk && (! $bulkCan || auth()->user()?->canAny((array) $bulkCan));
    $canBulkDelete = ! $bulkDeleteCan || auth()->user()?->can($bulkDeleteCan);
    $hasFilters = isset($filters) && trim((string) $filters) !== '';
    $placeholder = is_string($search) ? $search : __('kit.search_ph');
    $searchValue = is_string(request($searchName)) ? request($searchName) : '';
    $sizes = [10, 20, 50, 100];
@endphp
<div class="ui-table-card" data-bulk-scope="{{ $bulkId }}">
    @php $hasToolbar = $trash || $search || $hasFilters || isset($toolbar); @endphp
    @if($title || ($total !== null && ! $hasToolbar))
        <div class="ui-table-title">
            @if($title)<h2>{{ $title }}</h2>@else<span></span>@endif
            @if($total !== null)<span class="ui-count">{{ number_format($total) }}</span>@endif
        </div>
    @endif

    @if($trash || $search || $hasFilters || isset($toolbar))
        <div class="ui-toolbar">
            @if($trash)
                <div class="ui-tabs" role="tablist">
                    <a class="ui-tab {{ $isTrash ? '' : 'is-on' }}" href="{{ request()->fullUrlWithQuery(['trashed' => null, 'page' => null]) }}" role="tab"><i class="fa-solid fa-list" aria-hidden="true"></i>{{ __('kit.active') }}</a>
                    <a class="ui-tab is-trash {{ $isTrash ? 'is-on' : '' }}" href="{{ request()->fullUrlWithQuery(['trashed' => 1, 'page' => null]) }}" role="tab"><i class="fa-solid fa-trash-can" aria-hidden="true"></i>{{ __('kit.trash') }}</a>
                </div>
            @endif
            @if($search || $hasFilters)
                <form method="GET" action="{{ url()->current() }}" class="ui-filter" data-auto-submit>
                    @if($isTrash)<input type="hidden" name="trashed" value="1">@endif
                    @if(request()->filled('per_page'))<input type="hidden" name="per_page" value="{{ (int) request('per_page') }}">@endif
                    @if($search)
                        <div class="ui-search">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="search" name="{{ $searchName }}" value="{{ $searchValue }}" placeholder="{{ $placeholder }}" autocomplete="off" aria-label="{{ __('kit.search') }}">
                        </div>
                    @endif
                    @if($hasFilters){{ $filters }}@endif
                    <button class="btn btn-sm" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>{{ __('kit.search') }}</button>
                    @if(collect(request()->except(['page', 'per_page', 'trashed']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
                        <a class="btn btn-sm btn-ghost" href="{{ $isTrash ? url()->current().'?trashed=1' : url()->current() }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('kit.reset') }}</a>
                    @endif
                </form>
            @endif
            <div class="ui-toolbar-end">
                @isset($toolbar){{ $toolbar }}@endisset
                @if(! $title && $total !== null)<span class="ui-count" title="{{ __('kit.total') }}">{{ number_format($total) }}</span>@endif
            </div>
        </div>
    @endif

    @if($canBulk)
        <form id="{{ $bulkId }}" method="POST" action="{{ $bulk }}" class="ui-bulk" hidden data-bulk-bar>
            @csrf
            <span class="ui-bulk-count"><b data-bulk-n>0</b> {{ __('kit.selected') }}</span>
            <div class="ui-bulk-actions">
                @if(! $canBulkDelete || ! $bulkDelete)
                    {{-- no delete permission (or :bulk-delete="false", e.g. money rows that are voided one by one): only the extra actions below --}}
                @elseif($isTrash)
                    <button class="btn btn-sm btn-success" type="submit" name="action" value="restore" data-confirm="{{ __('kit.confirm_restore_selected') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('kit.restore') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('kit.restore_selected') }}</button>
                    <button class="btn btn-sm btn-danger" type="submit" name="action" value="force" data-confirm="{{ __('kit.confirm_force_selected') }}" data-confirm-ok="{{ __('kit.force_delete') }}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i>{{ __('kit.force_selected') }}</button>
                @else
                    <button class="btn btn-sm btn-danger" type="submit" name="action" value="delete" data-confirm="{{ __('kit.confirm_delete_selected') }}" data-confirm-ok="{{ __('ui.delete') }}"><i class="fa-solid fa-trash" aria-hidden="true"></i>{{ __('kit.delete_selected') }}</button>
                @endif
                @isset($bulkActions){{ $bulkActions }}@endisset
            </div>
        </form>
    @endif

    @if($isEmpty)
        <x-ui.empty :text="$empty ?? ($isTrash ? __('kit.trash_empty') : (request()->hasAny([$searchName, 'q']) ? __('kit.no_match') : __('ui.no_records')))" :icon="$isTrash ? 'fa-trash-can' : 'fa-folder-open'" />
    @else
        <div class="ui-table-wrap">
            <table {{ $attributes->class(['es-table']) }}>
                <thead>
                    <tr>
                        @if($canBulk)<th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>@endif
                        @if($serial)<th class="col-fit col-sl">{{ __('kit.sl') }}</th>@endif
                        {{ $head ?? '' }}
                    </tr>
                </thead>
                <tbody>{{ $slot }}</tbody>
            </table>
        </div>
    @endif

    @if($isPaginated && ($paginator->hasPages() || $paginator->total() > $sizes[0]))
        <div class="ui-table-foot">
            <span>{{ __('kit.showing', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => number_format($paginator->total())]) }}</span>
            @if($perPage)
                <form method="GET" action="{{ url()->current() }}" class="ui-per-page" data-auto-submit>
                    @foreach(request()->except(['page', 'per_page']) as $k => $v)
                        @if(is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <label for="pp-{{ $bulkId }}" style="margin:0">{{ __('kit.per_page') }}</label>
                    <select id="pp-{{ $bulkId }}" name="per_page">
                        @foreach($sizes as $s)<option value="{{ $s }}" @selected((int) $paginator->perPage() === $s)>{{ $s }}</option>@endforeach
                    </select>
                </form>
            @endif
            {{ $paginator->onEachSide(1)->links() }}
        </div>
    @endif
</div>
