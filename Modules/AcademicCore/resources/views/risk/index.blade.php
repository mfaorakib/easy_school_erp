@extends('layouts.admin')
@section('title', __('p10.at_risk_title'))

@section('content')
@php
    $query = array_filter(request()->only(['class_id', 'section_id', 'q', 'flag', 'severity']), fn ($v) => $v !== null && $v !== '');
    $icons = [
        'low_attendance' => 'fa-calendar-xmark', 'absent_streak' => 'fa-user-clock', 'late_arrivals' => 'fa-clock',
        'fee_due' => 'fa-money-bill-wave', 'fee_overdue' => 'fa-hourglass-end',
        'failed_subjects' => 'fa-file-circle-xmark', 'failed_result' => 'fa-file-circle-xmark',
        'low_behaviour' => 'fa-scale-unbalanced', 'follow_up' => 'fa-flag',
    ];
    $chipUrl = fn (array $extra) => route('academic.risk.index', array_merge(request()->only(['class_id', 'section_id', 'q']), $extra));
@endphp
<x-ui.page-head :title="__('p10.at_risk_title')" :subtitle="__('p10.at_risk_subtitle', ['n' => number_format($counts['students'])])">
    @can('students.view')
        @include('partials.export-menu', ['route' => 'academic.risk.export', 'params' => $query])
        <a href="{{ route('academic.risk.print', $query) }}" class="btn btn-ghost" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a>
        <a href="{{ route('academic.risk.print', $query + ['format' => 'pdf']) }}" class="btn btn-ghost" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>PDF</a>
    @endcan
    @can('settings.view')
        <a href="{{ route('academic.risk.settings') }}" class="btn btn-ghost"><i class="fa-solid fa-sliders" aria-hidden="true"></i>{{ __('p10.thresholds') }}</a>
    @endcan
</x-ui.page-head>

@include('academiccore::students.profile.partials._p10-styles')

@if($feesHidden)
    <div class="card"><span class="ui-cell-sub"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p10.fees_hidden_note') }}</span></div>
@endif

<div class="card">
    <ul class="p10-chips" aria-label="{{ __('p10.by_severity') }}">
        @foreach(['critical', 'warning', 'info'] as $sev)
            <li><a class="p10-chip is-{{ $sev }}" href="{{ $chipUrl(['severity' => $filters['severity'] === $sev ? null : $sev]) }}" @if($filters['severity'] === $sev) aria-current="true" style="outline:2px solid currentColor" @endif>
                {{ __('p10.severity_'.$sev) }}: {{ number_format($counts['by_severity'][$sev] ?? 0) }}
            </a></li>
        @endforeach
    </ul>
    <ul class="p10-chips" style="margin-top:.6rem" aria-label="{{ __('p10.by_flag') }}">
        @foreach($flagOptions as $code => $label)
            @continue($feesHidden && in_array($code, \Modules\AcademicCore\Services\StudentRiskService::FEE_CODES, true))
            <li><a class="p10-chip is-info" href="{{ $chipUrl(['flag' => $filters['flag'] === $code ? null : $code]) }}" @if($filters['flag'] === $code) aria-current="true" style="outline:2px solid currentColor" @endif>
                <i class="fa-solid {{ $icons[$code] ?? 'fa-circle-exclamation' }}" aria-hidden="true"></i>{{ $label }}: {{ number_format($counts['by_flag'][$code] ?? 0) }}
            </a></li>
        @endforeach
    </ul>
</div>

<x-ui.table :paginator="$rows" :search="__('p10.search_ph')" :empty="__('p10.none_at_risk')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$filters['class_id']" :placeholder="__('ui.class').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$filters['section_id']" :placeholder="__('ui.section').': '.__('ui.all')" />
        <x-form.select name="flag" :options="$flagOptions" :value="$filters['flag']" :placeholder="__('p10.col_flags').': '.__('ui.all')" />
        <x-form.select name="severity" :options="$severityOptions" :value="$filters['severity']" :placeholder="__('p10.col_severity').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('p10.col_severity') }}</th>
        <th>{{ __('p10.col_flags') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($rows as $row)
        @php
            $student = $students->get($row['id']);
            $record = $student?->liveRecord->first();
        @endphp
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ \App\Support\School::initial($row['name']) }}</span>
                    <div>
                        <div class="ui-cell-title">{{ $row['name'] }}</div>
                        <div class="ui-cell-sub">{{ __('a1.adm_no') }} {{ $student?->admission_no ?: '—' }}@if($student?->guardian?->guardian_name) · {{ $student->guardian->guardian_name }}@endif</div>
                    </div>
                </div>
            </td>
            <td>
                {{ $record?->schoolClass?->name ?? '—' }}@if($record?->section) · {{ $record->section->name }}@endif
                <div class="ui-cell-sub">{{ __('ui.roll') }} {{ $record?->roll_no ?? '—' }}</div>
            </td>
            <td><span class="p10-chip is-{{ $row['top'] }}">{{ __('p10.severity_'.$row['top']) }}</span></td>
            <td>
                <ul class="p10-chips">
                    @foreach($row['flags'] as $flag)
                        <li><span class="p10-chip is-{{ $flag['severity'] }}" title="{{ $flag['detail'] }}"><i class="fa-solid {{ $icons[$flag['code']] ?? 'fa-circle-exclamation' }}" aria-hidden="true"></i>{{ $flag['label'] }}</span></li>
                    @endforeach
                </ul>
                <div class="ui-cell-sub" style="margin-top:.3rem">{{ $row['flags'][0]['detail'] }}@if(count($row['flags']) > 1) · +{{ count($row['flags']) - 1 }}@endif</div>
            </td>
            <td class="ui-actions-cell">
                <a class="ui-act" href="{{ route('academic.students.show', $row['id']) }}" title="{{ __('ui.view') }}" aria-label="{{ __('ui.view') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view') }}</span></a>
                <a class="ui-act is-extra" href="{{ route('academic.students.timeline', $row['id']) }}" title="{{ __('p10.timeline_title') }}"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span>{{ __('p10.timeline_title') }}</span></a>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
