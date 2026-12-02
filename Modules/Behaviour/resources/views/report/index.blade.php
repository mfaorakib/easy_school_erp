@extends('layouts.admin')
@section('title', __('ui.behaviour_report'))

@section('content')
<x-ui.page-head :title="__('ui.behaviour_report')" :subtitle="__('a8.report_sub')">
    @foreach(['csv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $fmt => $label)
        <a class="btn btn-ghost" href="{{ route('behaviour.report.export', array_merge(['format' => $fmt], array_filter($filters))) }}"><i class="fa-solid fa-file-export" aria-hidden="true"></i>{{ $label }}</a>
    @endforeach
</x-ui.page-head>

<x-ui.table :paginator="$totals" :search="__('a8.search_student_ph')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a8.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('a8.all_sections')" />
        <x-form.select name="behaviour_type_id" :options="$types" :value="request('behaviour_type_id')" :placeholder="__('a8.all_types')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th class="col-num">{{ __('a8.records_col') }}</th>
        <th class="col-num">{{ __('a8.points_gained') }}</th>
        <th class="col-num">{{ __('a8.points_lost') }}</th>
        <th class="col-num">{{ __('ui.total_points') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($totals as $row)
        @php($rec = $row->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :id="$row->student_id">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_substr((string) $row->student?->full_name, 0, 1) }}</span>
                    <div><div class="ui-cell-title">{{ $row->student?->full_name }}</div><div class="ui-cell-sub">{{ $row->student?->admission_no }}</div></div>
                </div>
            </td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td class="col-num">{{ (int) $row->cnt }}</td>
            <td class="col-num"><x-ui.badge tone="success" :label="'+'.rtrim(rtrim(number_format((float) $row->gained, 2, '.', ''), '0'), '.')" /></td>
            <td class="col-num"><x-ui.badge tone="danger" :label="rtrim(rtrim(number_format((float) $row->lost, 2, '.', ''), '0'), '.') ?: '0'" /></td>
            <td class="col-num"><x-ui.badge :tone="$row->total >= 0 ? 'success' : 'danger'" :label="(($row->total > 0) ? '+' : '').rtrim(rtrim(number_format((float) $row->total, 2, '.', ''), '0'), '.') ?: '0'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('behaviour.records.index', ['student_id' => $row->student_id])" view-can="behaviour.view" :name="$row->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
