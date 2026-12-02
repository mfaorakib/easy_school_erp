@extends('layouts.admin')
@section('title', __('ui.classrooms'))

@section('content')
<x-ui.page-head :title="__('ui.classrooms')">
    <x-ui.btn-add :href="route('timetable.classrooms.create')" can="timetable.create" />
</x-ui.page-head>

<x-ui.table :paginator="$classrooms" search trash selectable
            :bulk="route('timetable.classrooms.bulk')" bulk-can="timetable.delete">
    <x-slot:head>
        <th>{{ __('ui.room_no') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($classrooms as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->room_no }}</div></td>
            <td class="col-num">{{ $c->capacity ?: '—' }}</td>
            <td><x-ui.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('timetable.classrooms.show', $c)" view-can="timetable.view"
                    :edit="route('timetable.classrooms.edit', $c)" edit-can="timetable.edit"
                    :delete="route('timetable.classrooms.destroy', $c)" delete-can="timetable.delete"
                    :restore="route('timetable.classrooms.restore', $c->id)"
                    :force="route('timetable.classrooms.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->room_no" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
