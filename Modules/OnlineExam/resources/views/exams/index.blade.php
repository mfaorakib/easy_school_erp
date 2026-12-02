@extends('layouts.admin')
@section('title', __('ui.online_exam').' — '.__('ui.exams'))

@section('content')
<x-ui.page-head :title="__('ui.online_exam').' — '.__('ui.exams')">
    <x-ui.btn-add :href="route('onlineexam.exams.create')" can="online_exam.create" />
</x-ui.page-head>

<x-ui.table :paginator="$exams" search trash selectable
            :bulk="route('onlineexam.exams.bulk')" bulk-can="online_exam.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :value="request('class_id')" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="section_id" :value="request('section_id')" :placeholder="__('ui.sections')" :options="$sections" />
        <x-form.select name="subject_id" :value="request('subject_id')" :placeholder="__('ui.subjects')" :options="$subjects" />
        <x-form.select name="published" :value="request('published')" :placeholder="__('ui.status')"
                       :options="['1' => __('ui.published'), '0' => __('a6.draft')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.classes') }} / {{ __('ui.sections') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.questions') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($exams as $exam)
        <x-ui.tr :loop="$loop" :row="$exam">
            <td>
                <div class="ui-cell-title">{{ $exam->title }}</div>
                <div class="ui-cell-sub">{{ $exam->subject?->name ?? '—' }}</div>
            </td>
            <td>{{ $exam->schoolClass?->name }} / {{ $exam->section?->name }}</td>
            <td>
                {{ $exam->exam_date ? $exam->exam_date->format('d M Y') : '—' }}
                @if($exam->start_time)
                    <div class="ui-cell-sub">{{ \App\Support\ExamTime::range($exam->start_time, $exam->end_time, \App\Support\ExamTime::time($exam->start_time)) }}</div>
                @endif
                @if($exam->duration_minutes)
                    <div class="ui-cell-sub">{{ \App\Support\ExamTime::duration((int) $exam->duration_minutes) }}</div>
                @endif
            </td>
            <td class="col-num">{{ $exam->questions_count }}<div class="ui-cell-sub">{{ $exam->totalMarks() + 0 }} {{ __('ui.marks') }}</div></td>
            <td><x-ui.badge :status="$exam->is_published ? 'published' : 'draft'" :label="$exam->is_published ? __('ui.published') : __('a6.draft')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('onlineexam.exams.show', $exam)" view-can="online_exam.view"
                    :edit="route('onlineexam.exams.edit', $exam)" edit-can="online_exam.edit"
                    :delete="route('onlineexam.exams.destroy', $exam)" delete-can="online_exam.delete"
                    :restore="route('onlineexam.exams.restore', $exam->id)"
                    :force="route('onlineexam.exams.force', $exam->id)"
                    :trashed="$exam->trashed()" :name="$exam->title">
                    @unless($exam->trashed())
                        @can('online_exam.edit')
                            <a href="{{ route('onlineexam.exams.questions', $exam) }}" class="ui-act is-extra" title="{{ __('ui.assign_questions') }}"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>{{ __('ui.assign_questions') }}</span></a>
                        @endcan
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
