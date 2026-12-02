@extends('layouts.admin')
@section('title', __('p9.title_activities'))

@section('content')
@php
    $kinds = collect(\Modules\AcademicCore\Models\StudentActivity::KINDS)->mapWithKeys(fn ($k) => [$k => __('p9.akind_'.$k)])->all();
    $levels = collect(\Modules\AcademicCore\Models\StudentActivity::LEVELS)->mapWithKeys(fn ($k) => [$k => __('p9.level_'.$k)])->all();
@endphp
@include('academiccore::students.care.lists._head', ['exportable' => true])

<x-ui.table :paginator="$items" :search="__('p9.search_activities_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'activities')"
            :bulk="route('academic.care.activities.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_activities_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        @include('academiccore::students.care.lists._year', ['years' => $years, 'yearId' => $yearId])
        <x-form.select name="kind" :options="$kinds" :value="request('kind')" :placeholder="__('p9.f_kind')" />
        <x-form.select name="level" :options="$levels" :value="request('level')" :placeholder="__('p9.f_level')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('p9.f_kind') }}</th>
        <th>{{ __('p9.f_title') }}</th>
        <th>{{ __('p9.f_level') }}</th>
        <th>{{ __('p9.f_position') }}</th>
        <th>{{ __('p9.certificate') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->activity_date?->format('d M Y') }}@if($r->end_date)<div class="ui-cell-sub">→ {{ $r->end_date->format('d M Y') }}</div>@endif</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td><x-ui.badge :tone="$r->isAward() ? 'warning' : 'info'" :label="__('p9.akind_'.$r->kind)" /></td>
            <td><div class="ui-cell-title">@if($r->isAward())<i class="fa-solid fa-trophy" aria-hidden="true"></i> @endif{{ $r->title }}</div>@if($r->organiser)<div class="ui-cell-sub">{{ $r->organiser }}</div>@endif</td>
            <td>{{ $r->level ? __('p9.level_'.$r->level) : '—' }}</td>
            <td>{{ $r->position ?: '—' }}</td>
            <td>
                @if($r->certificate_log_id && auth()->user()?->can('documents.generate'))
                    <a href="{{ route('documents.certificates.replay', $r->certificate_log_id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-certificate" aria-hidden="true"></i> {{ __('p9.view_certificate') }}</a>
                @elseif($r->certificate_log_id)
                    <x-ui.badge tone="success" :label="__('p9.issued')" />
                @else
                    —
                @endif
            </td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'activities'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
