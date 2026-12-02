@extends('layouts.admin')
@section('title', __('a5.lesson_progress_overview'))

@section('content')
<x-ui.page-head :title="__('a5.lesson_progress_overview')" />

{{-- A read-only roll-up: lessons are edited from their own list, so rows here carry View only. --}}
<x-ui.table :paginator="$lessons" search>
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('a5.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('a5.all_sections')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a5.title') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th>{{ __('ui.teacher') }}</th>
        <th>{{ __('a5.topics') }}</th>
        <th>{{ __('a5.progress') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($lessons as $lesson)
        <x-ui.tr :loop="$loop" :row="$lesson">
            <td><div class="ui-cell-title">{{ $lesson->title }}</div></td>
            <td>{{ optional($lesson->schoolClass)->name ?? '—' }} / {{ optional($lesson->section)->name ?? '—' }}</td>
            <td>{{ optional($lesson->subject)->name ?? '—' }}</td>
            <td>{{ optional($lesson->teacher)->full_name ?? '—' }}</td>
            <td><x-ui.badge tone="info">{{ $lesson->completed_count }} / {{ $lesson->topics_count }}</x-ui.badge></td>
            <td><x-ui.badge :tone="$lesson->progress() >= 100 ? 'success' : ($lesson->progress() > 0 ? 'warning' : 'muted')">{{ $lesson->progress() }}%</x-ui.badge></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('lesson.lessons.show', $lesson)" view-can="lesson.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
