@extends('layouts.admin')
@section('title', __('ui.grades'))

@section('content')
<x-ui.page-head :title="__('ui.grades')">
    <x-ui.btn-add :href="route('exam.grades.create')" can="examination.create" />
</x-ui.page-head>

<x-ui.table :paginator="$grades" search trash selectable
            :bulk="route('exam.grades.bulk')" bulk-can="examination.delete">
    <x-slot:head>
        <th>{{ __('ui.grade') }}</th>
        <th class="col-num">{{ __('ui.gpa') }}</th>
        <th>{{ __('a5.marks_range') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($grades as $g)
        <x-ui.tr :loop="$loop" :row="$g">
            <td><div class="ui-cell-title">{{ $g->name }}</div></td>
            <td class="col-num">{{ number_format($g->gpa, 2) }}</td>
            <td>{{ (int) $g->mark_from }} – {{ (int) $g->mark_upto }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('exam.grades.show', $g)" view-can="examination.view"
                    :edit="route('exam.grades.edit', $g)" edit-can="examination.edit"
                    :delete="route('exam.grades.destroy', $g)" delete-can="examination.delete"
                    :restore="route('exam.grades.restore', $g->id)"
                    :force="route('exam.grades.force', $g->id)"
                    :trashed="$g->trashed()" :name="$g->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
