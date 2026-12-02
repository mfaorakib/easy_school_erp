@extends('layouts.admin')
@section('title', __('ui.student_report'))

@section('content')
<x-ui.page-head :title="__('ui.student_report')">
    @include('reports::partials.export', ['route' => 'reports.students.export', 'params' => ['class_id' => $classId, 'section_id' => $sectionId, 'q' => request('q')]])
</x-ui.page-head>

<x-ui.table :paginator="$rows" :search="__('a4.rep_student_search_ph')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('a4.roll') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.admission_no') }}</th>
        <th>{{ __('a4.class') }}</th>
        <th>{{ __('a4.section') }}</th>
        <th>{{ __('ui.mobile') }}</th>
    </x-slot:head>
    @foreach($rows as $row)
        <x-ui.tr :loop="$loop">
            <td class="col-num">{{ $row['record']->roll_no ?? '—' }}</td>
            <td><div class="ui-cell-title">{{ $row['student']->full_name }}</div></td>
            <td>{{ $row['student']->admission_no }}</td>
            <td>{{ optional($row['record']->schoolClass)->name ?? '—' }}</td>
            <td>{{ optional($row['record']->section)->name ?? '—' }}</td>
            <td>{{ $row['student']->mobile ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
