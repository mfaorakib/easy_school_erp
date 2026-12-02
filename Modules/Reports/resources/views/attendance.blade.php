@extends('layouts.admin')
@section('title', __('ui.attendance_report'))

@section('content')
<x-ui.page-head :title="__('ui.attendance_report')" :subtitle="$summary ? $from.' → '.$to : null">
    @if($summary)
        @include('reports::partials.export', ['route' => 'reports.attendance.export', 'params' => ['class_id' => $classId, 'section_id' => $sectionId, 'from' => $from, 'to' => $to]])
    @endif
</x-ui.page-head>

<x-ui.table :paginator="$rows" :search="__('a4.rep_student_search_ph')"
            :empty="$summary === null ? __('a4.rep_select_class_section') : null">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('a4.choose')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('a4.choose')" />
        <x-form.input type="date" name="from" :value="$from" :aria-label="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="$to" :aria-label="__('ui.to_date')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('a4.roll') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.present') }}</th>
        <th class="col-num">{{ __('ui.late') }}</th>
        <th class="col-num">{{ __('ui.absent') }}</th>
        <th class="col-num">{{ __('ui.half_day') }}</th>
        <th class="col-num">{{ __('ui.holiday') }}</th>
        <th class="col-num">{{ __('ui.attendance_rate') }}</th>
    </x-slot:head>
    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td class="col-num">{{ $r['roll_no'] }}</td>
            <td><div class="ui-cell-title">{{ $r['student']->full_name }}</div></td>
            <td class="col-num">{{ $r['present'] }}</td>
            <td class="col-num">{{ $r['late'] }}</td>
            <td class="col-num">{{ $r['absent'] }}</td>
            <td class="col-num">{{ $r['half'] }}</td>
            <td class="col-num">{{ $r['holiday'] }}</td>
            <td class="col-num"><x-ui.badge :tone="$r['rate'] >= 90 ? 'success' : ($r['rate'] >= 75 ? 'warning' : 'danger')" :label="$r['rate'].'%'" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
