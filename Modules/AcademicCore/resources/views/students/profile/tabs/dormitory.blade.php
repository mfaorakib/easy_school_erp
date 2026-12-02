@php($scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId))
<x-ui.table :paginator="$d['rows']" :title="__('p5.dormitory').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_dormitory')">
    <x-slot:head>
        <th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.dormitory') }}</th><th>{{ __('p5.room') }}</th><th>{{ __('p5.room_type') }}</th><th class="col-num">{{ __('p5.cost') }}</th>
    </x-slot:head>
    @foreach($d['rows'] as $a)
        <x-ui.tr :loop="$loop">
            <td>{{ $ctx->yearTitle((int) $a->academic_year_id) }}</td>
            <td><div class="ui-cell-title">{{ $a->room?->dormitory?->name ?? '—' }}</div></td>
            <td>{{ $a->room?->room_no ?? '—' }}</td>
            <td>{{ $a->room?->type?->name ?? '—' }}</td>
            <td class="col-num">{{ $a->room ? number_format((float) $a->room->cost, 2) : '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
