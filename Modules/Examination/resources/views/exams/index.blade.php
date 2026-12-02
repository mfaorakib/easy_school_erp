@extends('layouts.admin')
@section('title', __('ui.exams'))

@section('content')
<x-ui.page-head :title="__('ui.exams')">
    <x-ui.btn-add :href="route('exam.exams.create')" can="examination.create" />
</x-ui.page-head>

<x-ui.table :paginator="$exams" search trash selectable
            :bulk="route('exam.exams.bulk')" bulk-can="examination.delete">
    <x-slot:filters>
        <x-form.select name="exam_type_id" :options="$types" :value="request('exam_type_id')" :placeholder="__('a5.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a5.type') }}</th>
        <th class="col-num">{{ __('a5.schedules') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($exams as $e)
        <x-ui.tr :loop="$loop" :row="$e">
            <td><div class="ui-cell-title">{{ $e->name }}</div></td>
            <td>{{ $e->type?->name ?? '—' }}</td>
            <td class="col-num">{{ $e->schedules_count }}</td>
            <td><x-ui.badge :status="$e->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('exam.exams.show', $e)" view-can="examination.view"
                    :edit="route('exam.exams.edit', $e)" edit-can="examination.edit"
                    :delete="route('exam.exams.destroy', $e)" delete-can="examination.delete"
                    :restore="route('exam.exams.restore', $e->id)"
                    :force="route('exam.exams.force', $e->id)"
                    :trashed="$e->trashed()" :name="$e->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
