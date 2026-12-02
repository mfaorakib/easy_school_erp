@extends('layouts.admin')
@section('title', __('ui.homework_overview'))

@section('content')
<x-ui.page-head :title="__('ui.homework_overview')" />

{{-- A read-only roll-up: homework is edited from its own list, so rows here carry View only. --}}
<x-ui.table :paginator="$homeworks" search>
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('a5.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('a5.all_sections')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a5.title') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th>{{ __('ui.teacher') }}</th>
        <th>{{ __('a5.homework_date') }}</th>
        <th>{{ __('a5.submission') }}</th>
        <th>{{ __('a5.evaluated') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($homeworks as $h)
        <x-ui.tr :loop="$loop" :row="$h">
            <td><div class="ui-cell-title">{{ $h->title }}</div></td>
            <td>{{ optional($h->schoolClass)->name ?? '—' }} / {{ optional($h->section)->name ?? '—' }}</td>
            <td>{{ optional($h->subject)->name ?? '—' }}</td>
            <td>{{ optional($h->teacher)->full_name ?? '—' }}</td>
            <td>{{ optional($h->homework_date)->format('d M Y') }}</td>
            <td>{{ optional($h->submission_date)->format('d M Y') }}</td>
            <td><x-ui.badge tone="info">{{ $h->completed_count }} / {{ $h->students_count }}</x-ui.badge></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('homework.homeworks.show', $h)" view-can="homework.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
