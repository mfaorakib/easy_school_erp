@extends('layouts.admin')
@section('title', __('ui.periods'))

@section('content')
<x-ui.page-head :title="__('ui.periods')">
    <x-ui.btn-add :href="route('timetable.periods.create')" can="timetable.create" />
</x-ui.page-head>

<x-ui.table :paginator="$periods" search trash selectable
            :bulk="route('timetable.periods.bulk')" bulk-can="timetable.delete">
    <x-slot:head>
        <th>{{ __('ui.period_name') }}</th>
        <th>{{ __('a5.time') }}</th>
        <th>{{ __('ui.break') }}</th>
        <th class="col-num">{{ __('a5.position') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($periods as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td><div class="ui-cell-title">{{ $p->name }}</div></td>
            <td>{{ $p->timeLabel() }}</td>
            <td>@if($p->is_break)<x-ui.badge tone="warning">{{ __('a5.yes') }}</x-ui.badge>@else — @endif</td>
            <td class="col-num">{{ $p->position }}</td>
            <td><x-ui.badge :status="$p->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('timetable.periods.show', $p)" view-can="timetable.view"
                    :edit="route('timetable.periods.edit', $p)" edit-can="timetable.edit"
                    :delete="route('timetable.periods.destroy', $p)" delete-can="timetable.delete"
                    :restore="route('timetable.periods.restore', $p->id)"
                    :force="route('timetable.periods.force', $p->id)"
                    :trashed="$p->trashed()" :name="$p->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
