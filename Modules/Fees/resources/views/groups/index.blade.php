@extends('layouts.admin')
@section('title', __('ui.fee_groups'))

@section('content')
<x-ui.page-head :title="__('ui.fee_groups')">
    <x-ui.btn-add :href="route('fees.groups.create')" can="fees.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$groups" search trash selectable
            :bulk="route('fees.groups.bulk')" bulk-can="fees.masters.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.description') }}</th>
        <th class="col-num">{{ __('ui.fee_masters') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($groups as $g)
        <x-ui.tr :loop="$loop" :row="$g">
            <td><div class="ui-cell-title">{{ $g->name }}</div></td>
            <td>{{ $g->description ?: '—' }}</td>
            <td class="col-num">{{ $g->masters_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.groups.show', $g)" view-can="fees.masters.view"
                    :edit="route('fees.groups.edit', $g)" edit-can="fees.masters.edit"
                    :delete="route('fees.groups.destroy', $g)" delete-can="fees.masters.delete"
                    :restore="route('fees.groups.restore', $g->id)"
                    :force="route('fees.groups.force', $g->id)"
                    :trashed="$g->trashed()" :name="$g->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
