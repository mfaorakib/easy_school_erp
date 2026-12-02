@extends('layouts.admin')
@section('title', $student->full_name.' — '.__('p9.care_file'))

@section('content')
@php
    $rec = $student->liveRecord->first();
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<x-ui.page-head :title="$student->full_name.' — '.__('p9.care_file')"
                :subtitle="__('a1.adm_no').' '.$student->admission_no.($rec ? ' · '.trim(($rec->schoolClass?->name ?? '').' '.($rec->section?->name ?? '')) : '')"
                :back="route('academic.students.show', $student)">
    @can('students.view')
        <a href="{{ route('academic.students.show', $student) }}" class="btn btn-ghost"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i>{{ __('p9.student_profile') }}</a>
    @endcan
</x-ui.page-head>

{{-- At a glance --}}
<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('p9.f_blood_group') }}</dt><dd>@if($summary['blood_group'])<x-ui.badge tone="info" :label="$summary['blood_group']" />@else — @endif</dd></div>
        <div class="is-wide">
            <dt>{{ __('p9.f_allergies') }}</dt>
            <dd>@forelse($summary['allergies'] as $a)<x-ui.badge tone="danger" :label="$a" />@empty<span class="ui-cell-sub">{{ __('p9.no_allergies_recorded') }}</span>@endforelse</dd>
        </div>
        <div>
            <dt>{{ __('p9.last_measurement') }}</dt>
            <dd>
                @if($summary['last_measurement'])
                    {{ $summary['last_measurement']['height_cm'] !== null ? $fmt($summary['last_measurement']['height_cm']).' cm' : '' }}
                    {{ $summary['last_measurement']['weight_kg'] !== null ? $fmt($summary['last_measurement']['weight_kg']).' kg' : '' }}
                    @if($summary['last_measurement']['bmi'] !== null)<div class="ui-cell-sub">{{ __('p9.bmi') }} {{ $summary['last_measurement']['bmi'] }} · {{ $summary['last_measurement']['date']?->format('d M Y') }}</div>@endif
                @else — @endif
            </dd>
        </div>
        <div><dt>{{ __('p9.vaccinations_due') }}</dt><dd>@if($summary['vaccinations_due'] > 0)<x-ui.badge tone="danger" :label="(string) $summary['vaccinations_due']" />@else 0 @endif</dd></div>
        <div><dt>{{ __('p9.followups_due') }}</dt><dd>@if($summary['followups_due_count'] > 0)<x-ui.badge tone="danger" :label="(string) $summary['followups_due_count']" />@else 0 @endif</dd></div>
        <div><dt>{{ __('p9.emergency_contacts') }}</dt><dd>{{ $summary['emergency_contacts_count'] }}</dd></div>
        <div><dt>{{ __('p9.awards') }}</dt><dd>{{ $summary['awards_count'] }}</dd></div>
        <div class="is-wide"><dt>{{ __('p9.authorised_pickup') }}</dt><dd>{{ $summary['pickup_persons']->pluck('name')->implode(', ') ?: '—' }}</dd></div>
    </dl>
</div>

@include('academiccore::students.profile.partials.health', ['student' => $student])
@include('academiccore::students.profile.partials.contacts', ['student' => $student])
@include('academiccore::students.profile.partials.meetings', ['student' => $student])
@include('academiccore::students.profile.partials.activities', ['student' => $student])
@endsection
