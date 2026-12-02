@extends('layouts.admin')
@section('title', __('ui.question_bank'))

@section('content')
<x-ui.page-head :title="__('ui.question_bank')">
    <x-ui.btn-add :href="route('onlineexam.questions.create')" can="online_exam.create" />
</x-ui.page-head>

<x-ui.table :paginator="$questions" search trash selectable
            :bulk="route('onlineexam.questions.bulk')" bulk-can="online_exam.delete">
    <x-slot:filters>
        <x-form.select name="type" :value="request('type')" :placeholder="__('ui.type')"
                       :options="['mcq' => __('ui.mcq'), 'truefalse' => __('ui.true_false'), 'fill' => __('ui.fill_blank')]" />
        <x-form.select name="question_group_id" :value="request('question_group_id')" :placeholder="__('ui.question_groups')" :options="$groups" />
        <x-form.select name="class_id" :value="request('class_id')" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="difficulty" :value="request('difficulty')" :placeholder="__('ui.difficulty')"
                       :options="['easy' => __('ui.qb_easy'), 'medium' => __('ui.qb_medium'), 'hard' => __('ui.qb_hard')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.question_groups') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th class="col-num">{{ __('ui.marks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>
                <div class="ui-cell-title">{{ \Illuminate\Support\Str::limit($q->question, 80) }}</div>
                <div class="ui-cell-sub">{{ __('a6.difficulty_'.$q->difficulty) }}</div>
            </td>
            <td><x-ui.badge tone="info" :label="__('a6.type_'.$q->type)" /></td>
            <td>{{ $q->group?->title ?? '—' }}</td>
            <td>{{ $q->schoolClass?->name ?? __('ui.all') }}</td>
            <td class="col-num">{{ $q->marks + 0 }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('onlineexam.questions.show', $q)" view-can="online_exam.view"
                    :edit="route('onlineexam.questions.edit', $q)" edit-can="online_exam.edit"
                    :delete="route('onlineexam.questions.destroy', $q)" delete-can="online_exam.delete"
                    :restore="route('onlineexam.questions.restore', $q->id)"
                    :force="route('onlineexam.questions.force', $q->id)"
                    :trashed="$q->trashed()" :name="\Illuminate\Support\Str::limit($q->question, 40)" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
