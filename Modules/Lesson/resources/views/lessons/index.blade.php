@extends('layouts.admin')
@section('title', __('ui.lessons'))

@section('content')
<x-ui.page-head :title="__('ui.lessons')">
    <x-ui.btn-add :href="route('lesson.lessons.create')" can="lesson.create" />
</x-ui.page-head>

<x-ui.table :paginator="$lessons" search trash selectable
            :bulk="route('lesson.lessons.bulk')" bulk-can="lesson.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a5.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('a5.all_sections')" />
        <x-form.select name="subject_id" :options="$subjects" :value="request('subject_id')" :placeholder="__('a5.all_subjects')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('a5.progress') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($lessons as $lesson)
        <x-ui.tr :loop="$loop" :row="$lesson">
            <td><div class="ui-cell-title">{{ $lesson->title }}</div></td>
            <td>{{ optional($lesson->schoolClass)->name }}@if($lesson->section) · {{ $lesson->section->name }}@endif</td>
            <td>{{ optional($lesson->subject)->name }}</td>
            <td>{{ $lesson->lesson_date ? $lesson->lesson_date->format('d M Y') : '—' }}</td>
            <td><x-ui.badge :tone="$lesson->progress() >= 100 ? 'success' : ($lesson->progress() > 0 ? 'warning' : 'muted')">{{ $lesson->progress() }}%</x-ui.badge></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('lesson.lessons.show', $lesson)" view-can="lesson.view"
                    :edit="route('lesson.lessons.edit', $lesson)" edit-can="lesson.edit"
                    :delete="route('lesson.lessons.destroy', $lesson)" delete-can="lesson.delete"
                    :restore="route('lesson.lessons.restore', $lesson->id)"
                    :force="route('lesson.lessons.force', $lesson->id)"
                    :trashed="$lesson->trashed()" :name="$lesson->title">
                    @unless($lesson->trashed())
                        <a href="{{ route('lesson.topics.index', ['lesson_id' => $lesson->id]) }}" class="ui-act is-extra" title="{{ __('a5.topics') }}"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>{{ __('a5.topics') }}</span></a>
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
