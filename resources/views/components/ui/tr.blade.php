{{--
    A table row for <x-ui.table>: adds the serial number (continues across
    pages) and the bulk-select checkbox, and dims a trashed record.

        <x-ui.tr :loop="$loop" :row="$item"> <td>…</td> </x-ui.tr>

    `row` is the model (its id feeds the bulk checkbox, trashed() dims the row).
    Without a `row`, pass `:id` and `:trashed` yourself.
--}}
@aware(['paginator' => null, 'serial' => true, 'selectable' => false, 'bulk' => null, 'bulkCan' => null])
@props(['loop' => null, 'row' => null, 'id' => null, 'trashed' => null])
@php
    $rid = $id ?? ($row?->getKey());
    $isTrashed = $trashed ?? ($row && method_exists($row, 'trashed') ? $row->trashed() : false);
    // Same rule as <x-ui.table>: holding ANY of the bulk permissions ticks the rows (can() on a list would need ALL of them).
    $canBulk = $selectable && $bulk && (! $bulkCan || auth()->user()?->canAny((array) $bulkCan));
    if ($loop) {
        $n = ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $paginator->firstItem())
            ? $paginator->firstItem() + $loop->index
            : $loop->iteration;
    } else {
        $n = null;
    }
@endphp
<tr {{ $attributes->class(['is-trashed' => $isTrashed]) }}>
    @if($canBulk)<td class="col-check" data-label=""><input type="checkbox" name="ids[]" value="{{ $rid }}" data-check-row aria-label="{{ __('kit.select_row') }}"></td>@endif
    @if($serial)<td class="col-fit col-sl" data-label="{{ __('kit.sl') }}">{{ $n }}</td>@endif
    {{ $slot }}
</tr>
