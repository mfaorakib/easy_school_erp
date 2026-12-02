@extends('layouts.admin')
@section('title', __('ui.fee_types'))

@section('content')
<x-ui.page-head :title="__('ui.fee_types')">
    <x-ui.btn-add :href="route('fees.types.create')" can="fees.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable
            :bulk="route('fees.types.bulk')" bulk-can="fees.masters.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a4.code') }}</th>
        <th class="col-num">{{ __('ui.fee_masters') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div>@if($t->description)<div class="ui-cell-sub">{{ $t->description }}</div>@endif</td>
            <td>{{ $t->code ?: '—' }}</td>
            <td class="col-num">{{ $t->masters_count }}</td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.types.show', $t)" view-can="fees.masters.view"
                    :edit="route('fees.types.edit', $t)" edit-can="fees.masters.edit"
                    :delete="route('fees.types.destroy', $t)" delete-can="fees.masters.delete"
                    :restore="route('fees.types.restore', $t->id)"
                    :force="route('fees.types.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
