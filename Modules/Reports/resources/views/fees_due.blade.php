@extends('layouts.admin')
@section('title', __('ui.fees_due_report'))

@section('content')
<x-ui.page-head :title="__('ui.fees_due_report')" :subtitle="$year ? __('a4.rep_due_year', ['year' => $year->title]) : null">
    @include('reports::partials.export', ['route' => 'reports.fees.due.export', 'params' => ['class_id' => $classId, 'section_id' => $sectionId, 'academic_year_id' => $yearId]])
</x-ui.page-head>

<x-ui.detail :items="[__('ui.total_due') => number_format($data['total_due'], 2)]" />

<x-ui.table :paginator="$rows" :search="__('a4.rep_student_search_ph')" :empty="__('a4.rep_no_dues')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('ui.all')" />
        {{-- A past session's dues survive the students being promoted out of it; leaving this blank shows the live roster. --}}
        <x-form.select name="academic_year_id" :options="$years" :value="$yearId" :placeholder="__('a4.rep_current_roster')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('a4.roll') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.admission_no') }}</th>
        <th class="col-num">{{ __('a4.net') }}</th>
        <th class="col-num">{{ __('a4.paid_settled') }}</th>
        <th class="col-num">{{ __('ui.due') }}</th>
    </x-slot:head>
    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td class="col-num">{{ $r['roll_no'] }}</td>
            <td><div class="ui-cell-title">{{ $r['student']->full_name }}</div></td>
            <td>{{ $r['student']->admission_no }}</td>
            <td class="col-num">{{ number_format($r['net'], 2) }}</td>
            <td class="col-num">{{ number_format($r['settled'], 2) }}</td>
            <td class="col-num"><x-ui.badge tone="danger" :label="number_format($r['due'], 2)" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
