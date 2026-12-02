@extends('layouts.admin')
@section('title', __('ui.guardian_report'))

@section('content')
<x-ui.page-head :title="__('ui.guardian_report')">
    @include('reports::partials.export', ['route' => 'reports.guardians.export', 'params' => ['class_id' => $classId, 'section_id' => $sectionId]])
</x-ui.page-head>

<x-ui.table :paginator="$rows" :search="__('a4.rep_guardian_search_ph')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.guardian') }}</th>
        <th>{{ __('a4.relation') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('a4.email') }}</th>
    </x-slot:head>
    @foreach($rows as $row)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $row['student']->full_name }}</div></td>
            <td>{{ optional($row['guardian'])->guardian_name ?: optional($row['guardian'])->father_name ?: '—' }}</td>
            <td>{{ optional($row['guardian'])->guardian_relation ?: '—' }}</td>
            <td>{{ optional($row['guardian'])->guardian_mobile ?: optional($row['guardian'])->father_mobile ?: '—' }}</td>
            <td>{{ optional($row['guardian'])->guardian_email ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
