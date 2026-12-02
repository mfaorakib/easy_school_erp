@extends('layouts.admin')
@section('title', __('ui.student_leave'))

@section('content')
@php $pending = $application->isPending() && ! $application->trashed(); @endphp
<x-ui.page-head :title="__('a2.leave_of', ['name' => optional($application->student)->full_name ?? '—'])" :subtitle="__('ui.student_leave')" :back="route('leave.student.index')">
    @if($pending)
        <a href="{{ route('leave.student.edit', $application) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endif
</x-ui.page-head>

<x-ui.detail :items="[
    __('a2.student') => optional($application->student)->full_name,
    __('ui.leave_types') => optional($application->type)->name,
    __('ui.from_date') => $application->from_date?->format('d M Y'),
    __('ui.to_date') => $application->to_date?->format('d M Y'),
    __('ui.days') => $application->days,
    __('ui.reviewed_by') => optional($application->reviewer)->name,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$application->status" :label="__('a2.status_'.$application->status)" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.reason') }}</dt><dd>{{ $application->reason ?: '—' }}</dd></div>
    @if($application->review_note)
        <div class="is-wide"><dt>{{ __('a2.review_note') }}</dt><dd>{{ $application->review_note }}</dd></div>
    @endif
</x-ui.detail>

@if($pending)
    <div class="card" id="review">
        <h3 style="margin-top:0">{{ __('a2.review') }}</h3>
        <x-form :action="route('leave.student.review', $application)" :card="false" :submit="__('ui.approve')">
            <input type="hidden" name="status" value="approved">
            <x-form.textarea name="review_note" :label="__('a2.review_note')" maxlength="255" rows="2" />
            <x-slot:actions>
                <button type="submit" name="status" value="rejected" class="btn btn-danger" formnovalidate><i class="fa-solid fa-xmark" aria-hidden="true"></i>{{ __('ui.reject') }}</button>
            </x-slot:actions>
        </x-form>
    </div>
@endif
@endsection
