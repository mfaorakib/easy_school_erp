@extends('layouts.admin')
@section('title', __('ui.behaviour_types'))

@section('content')
<x-ui.page-head :title="__('ui.behaviour_types')">
    <x-ui.btn-add :href="route('behaviour.types.create')" can="behaviour.create" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable
            :bulk="route('behaviour.types.bulk')" bulk-can="behaviour.delete">
    <x-slot:filters>
        <x-form.select name="kind" :value="request('kind')" :placeholder="__('a8.all_kinds')"
                       :options="['reward' => __('a8.reward'), 'penalty' => __('a8.penalty')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a8.title') }}</th>
        <th class="col-num">{{ __('ui.points') }}</th>
        <th class="col-num">{{ __('a8.records_col') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $type)
        <x-ui.tr :loop="$loop" :row="$type">
            <td><div class="ui-cell-title">{{ $type->title }}</div></td>
            <td class="col-num"><x-ui.badge :tone="$type->point >= 0 ? 'success' : 'danger'" :label="($type->point > 0 ? '+' : '').rtrim(rtrim(number_format($type->point, 2, '.', ''), '0'), '.')" /></td>
            <td class="col-num">{{ $type->records_count }}</td>
            <td><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" :label="$type->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('behaviour.types.show', $type)" view-can="behaviour.view"
                    :edit="route('behaviour.types.edit', $type)" edit-can="behaviour.edit"
                    :delete="route('behaviour.types.destroy', $type)" delete-can="behaviour.delete"
                    :restore="route('behaviour.types.restore', $type->id)"
                    :force="route('behaviour.types.force', $type->id)"
                    :trashed="$type->trashed()" :name="$type->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
