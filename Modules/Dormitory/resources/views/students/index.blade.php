@extends('layouts.admin')
@section('title', __('ui.room_allocation'))

@section('content')
<x-ui.page-head :title="__('ui.room_allocation')">
    <x-ui.btn-add :href="route('dormitory.students.create')" can="dormitory.edit" />
</x-ui.page-head>

<x-ui.table :paginator="$allocations" search trash selectable
            :bulk="route('dormitory.students.bulk')" bulk-can="dormitory.delete"
            :empty="request()->boolean('trashed') ? null : __('a8.no_students_allocated')">
    <x-slot:filters>
        <x-form.select name="dormitory_id" :options="$dormitories" :value="request('dormitory_id')" :placeholder="__('a8.all_dormitories')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('ui.dormitory') }}</th>
        <th>{{ __('ui.room') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($allocations as $a)
        @php($rec = $a->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_substr((string) $a->student?->full_name, 0, 1) }}</span>
                    <div><div class="ui-cell-title">{{ $a->student?->full_name }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></div>
                </div>
            </td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td>{{ $a->room?->dormitory?->name ?: '—' }}</td>
            <td><x-ui.badge tone="info" :label="$a->room?->room_no ?? '—'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('dormitory.students.show', $a)" view-can="dormitory.view"
                    :edit="route('dormitory.students.edit', $a)" edit-can="dormitory.edit"
                    :delete="route('dormitory.students.destroy', $a)" delete-can="dormitory.delete"
                    :restore="route('dormitory.students.restore', $a->id)"
                    :force="route('dormitory.students.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
