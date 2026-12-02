@extends('layouts.admin')
@section('title', __('ui.dormitories'))

@section('content')
<x-ui.page-head :title="__('ui.dormitories')">
    <x-ui.btn-add :href="route('dormitory.dormitories.create')" can="dormitory.create" />
</x-ui.page-head>

<x-ui.table :paginator="$dormitories" search trash selectable
            :bulk="route('dormitory.dormitories.bulk')" bulk-can="dormitory.delete">
    <x-slot:filters>
        <x-form.select name="type" :value="request('type')" :placeholder="__('a8.all_types')"
                       :options="['boys' => __('a8.type_boys'), 'girls' => __('a8.type_girls'), 'mixed' => __('a8.type_mixed')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.address') }}</th>
        <th class="col-num">{{ __('ui.rooms') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($dormitories as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td><div class="ui-cell-title">{{ $d->name }}</div></td>
            <td><x-ui.badge :tone="$d->type === 'girls' ? 'danger' : ($d->type === 'boys' ? 'info' : 'muted')" :label="__('a8.type_'.$d->type)" /></td>
            <td>{{ $d->address ?: '—' }}</td>
            <td class="col-num">{{ $d->rooms_count }}</td>
            <td><x-ui.badge :status="$d->is_active ? 'active' : 'inactive'" :label="$d->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('dormitory.dormitories.show', $d)" view-can="dormitory.view"
                    :edit="route('dormitory.dormitories.edit', $d)" edit-can="dormitory.edit"
                    :delete="route('dormitory.dormitories.destroy', $d)" delete-can="dormitory.delete"
                    :restore="route('dormitory.dormitories.restore', $d->id)"
                    :force="route('dormitory.dormitories.force', $d->id)"
                    :trashed="$d->trashed()" :name="$d->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
