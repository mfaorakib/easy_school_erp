@extends('layouts.admin')
@section('title', __('ui.fee_types'))

@section('content')
<x-ui.page-head :title="$type->name" :subtitle="__('ui.fee_types')" :back="route('fees.types.index')">
    @can('fees.masters.edit')
        <a href="{{ route('fees.types.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $type->name,
    __('a4.code') => $type->code,
    __('ui.description') => $type->description,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :paginator="$masters" :title="__('ui.fee_masters')" :per-page="false">
    <x-slot:head>
        <th>{{ __('a4.group') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($masters as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td>{{ $m->group?->name ?? '—' }}</td>
            <td>{{ $m->schoolClass?->name ?? __('a4.any_class') }}</td>
            <td class="col-num">{{ number_format($m->amount, 2) }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('fees.masters.show', $m)" view-can="fees.masters.view" :edit="route('fees.masters.edit', $m)" edit-can="fees.masters.edit" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
