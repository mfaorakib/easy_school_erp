@php($scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId))
<x-ui.table :paginator="$d['rows']" :title="__('p5.transport').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_transport')">
    <x-slot:head>
        <th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.route') }}</th><th>{{ __('p5.start_end') }}</th><th class="col-num">{{ __('p5.fare') }}</th><th>{{ __('p5.vehicle') }}</th><th>{{ __('p5.driver') }}</th>
    </x-slot:head>
    @foreach($d['rows'] as $t)
        <x-ui.tr :loop="$loop">
            <td>{{ $ctx->yearTitle((int) $t->academic_year_id) }}</td>
            <td><div class="ui-cell-title">{{ $t->route?->name ?? '—' }}</div></td>
            <td>{{ $t->route?->start_point ?: '—' }} → {{ $t->route?->end_point ?: '—' }}</td>
            <td class="col-num">{{ $t->route ? number_format((float) $t->route->fare, 2) : '—' }}</td>
            <td dir="ltr">{{ $t->vehicle?->vehicle_no ?? '—' }}@if($t->vehicle?->model)<div class="ui-cell-sub">{{ $t->vehicle->model }}</div>@endif</td>
            <td>{{ $t->vehicle?->driver_name ?: '—' }}@if($t->vehicle?->driver_phone)<div class="ui-cell-sub" dir="ltr">{{ $t->vehicle->driver_phone }}</div>@endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
