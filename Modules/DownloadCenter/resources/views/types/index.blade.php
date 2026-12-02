@extends('layouts.admin')
@section('title', __('ui.content_types'))

@section('content')
<x-ui.page-head :title="__('ui.content_types')">
    <x-ui.btn-add :href="route('downloadcenter.types.create')" can="download_center.create" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable
            :bulk="route('downloadcenter.types.bulk')" bulk-can="download_center.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.contents') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $type)
        <x-ui.tr :loop="$loop" :row="$type">
            <td><div class="ui-cell-title">{{ $type->name }}</div></td>
            <td class="col-num">{{ $type->contents_count }}</td>
            <td><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" :label="$type->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('downloadcenter.types.show', $type)" view-can="download_center.view"
                    :edit="route('downloadcenter.types.edit', $type)" edit-can="download_center.edit"
                    :delete="route('downloadcenter.types.destroy', $type)" delete-can="download_center.delete"
                    :restore="route('downloadcenter.types.restore', $type->id)"
                    :force="route('downloadcenter.types.force', $type->id)"
                    :trashed="$type->trashed()" :name="$type->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
