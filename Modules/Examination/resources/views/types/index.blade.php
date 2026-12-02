@extends('layouts.admin')
@section('title', __('ui.exam_types'))

@section('content')
<x-ui.page-head :title="__('ui.exam_types')">
    <x-ui.btn-add :href="route('exam.types.create')" can="examination.create" />
</x-ui.page-head>

<x-ui.table :paginator="$types" search trash selectable
            :bulk="route('exam.types.bulk')" bulk-can="examination.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.exams') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($types as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div></td>
            <td class="col-num">{{ $t->exams_count }}</td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('exam.types.show', $t)" view-can="examination.view"
                    :edit="route('exam.types.edit', $t)" edit-can="examination.edit"
                    :delete="route('exam.types.destroy', $t)" delete-can="examination.delete"
                    :restore="route('exam.types.restore', $t->id)"
                    :force="route('exam.types.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
