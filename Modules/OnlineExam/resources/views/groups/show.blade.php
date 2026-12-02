@extends('layouts.admin')
@section('title', __('ui.question_groups'))

@section('content')
<x-ui.page-head :title="$group->title" :subtitle="__('ui.question_groups')" :back="route('onlineexam.groups.index')">
    @can('online_exam.edit')
        <a href="{{ route('onlineexam.groups.edit', $group) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $group->title }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$group->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('ui.questions') }}</dt><dd>{{ $questions->total() }}</dd></div>
</x-ui.detail>

<x-ui.table :paginator="$questions" :title="__('ui.questions')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>{{ \Illuminate\Support\Str::limit($q->question, 90) }}</td>
            <td><x-ui.badge tone="info" :label="__('a6.type_'.$q->type)" /></td>
            <td class="col-num">{{ $q->marks + 0 }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('onlineexam.questions.show', $q)" view-can="online_exam.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
