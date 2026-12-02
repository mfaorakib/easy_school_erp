@extends('layouts.admin')
@section('title', __('ui.assign_questions'))

@section('content')
<x-ui.page-head :title="$exam->title.' — '.__('ui.assign_questions')" :back="route('onlineexam.exams.index')">
    <button type="submit" form="assign-form" class="btn"><i class="fa-solid fa-check" aria-hidden="true"></i>{{ __('ui.save') }}</button>
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a6.assigned_questions') }}</dt><dd>{{ count($assignedIds) }}</dd></div>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ $assignedMarks + 0 }}</dd></div>
    <div class="is-wide"><dt>{{ __('a6.assign_help_title') }}</dt><dd style="font-weight:500">{{ __('a6.assign_help') }}</dd></div>
</x-ui.detail>

{{-- The ticked rows (and the ids shown on this page) belong to this form through their form="" attribute,
     so the table's own search/filter form can sit inside the card without nesting forms. --}}
<form id="assign-form" method="POST" action="{{ route('onlineexam.exams.questions.sync', $exam) }}">
    @csrf @method('PUT')
    <input type="hidden" name="scoped" value="1">
    <input type="hidden" name="return_page" value="{{ $available->currentPage() }}">
    <input type="hidden" name="return_per_page" value="{{ $available->perPage() }}">
</form>

<x-ui.table :paginator="$available" search :empty="__('a6.no_questions_for_exam')">
    <x-slot:filters>
        <x-form.select name="type" :value="request('type')" :placeholder="__('ui.type')"
                       :options="['mcq' => __('ui.mcq'), 'truefalse' => __('ui.true_false'), 'fill' => __('ui.fill_blank')]" />
        <x-form.select name="question_group_id" :value="request('question_group_id')" :placeholder="__('ui.question_groups')" :options="$groups" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>
        <th>{{ __('ui.questions') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.question_groups') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($available as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td class="col-check" data-label="">
                <input type="hidden" form="assign-form" name="page_ids[]" value="{{ $q->id }}">
                <input type="checkbox" data-check-row form="assign-form" name="question_ids[]" value="{{ $q->id }}"
                       @checked(in_array($q->id, $assignedIds)) aria-label="{{ __('kit.select_row') }}">
            </td>
            <td>{{ \Illuminate\Support\Str::limit($q->question, 90) }}</td>
            <td><x-ui.badge tone="info" :label="__('a6.type_'.$q->type)" /></td>
            <td>{{ $q->group?->title ?? '—' }}</td>
            <td class="col-num">{{ $q->marks + 0 }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('onlineexam.questions.show', $q)" view-can="online_exam.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<div style="margin-top:1rem">
    <button type="submit" form="assign-form" class="btn"><i class="fa-solid fa-check" aria-hidden="true"></i>{{ __('ui.save') }}</button>
    <a href="{{ route('onlineexam.exams.index') }}" class="btn btn-ghost">{{ __('ui.cancel') }}</a>
</div>
@endsection
