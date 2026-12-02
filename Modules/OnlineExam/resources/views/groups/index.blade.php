@extends('layouts.admin')
@section('title', __('ui.question_groups'))

@section('content')
<x-ui.page-head :title="__('ui.question_groups')">
    <x-ui.btn-add :href="route('onlineexam.groups.create')" can="online_exam.create" />
</x-ui.page-head>

<x-ui.table :paginator="$groups" search trash selectable
            :bulk="route('onlineexam.groups.bulk')" bulk-can="online_exam.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.questions') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($groups as $g)
        <x-ui.tr :loop="$loop" :row="$g">
            <td><div class="ui-cell-title">{{ $g->title }}</div></td>
            <td class="col-num">{{ $g->questions_count }}</td>
            <td><x-ui.badge :status="$g->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('onlineexam.groups.show', $g)" view-can="online_exam.view"
                    :edit="route('onlineexam.groups.edit', $g)" edit-can="online_exam.edit"
                    :delete="route('onlineexam.groups.destroy', $g)" delete-can="online_exam.delete"
                    :restore="route('onlineexam.groups.restore', $g->id)"
                    :force="route('onlineexam.groups.force', $g->id)"
                    :trashed="$g->trashed()" :name="$g->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
