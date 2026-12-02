@extends('layouts.admin')
@section('title', __('ui.resignations'))

@section('content')
@php $staff = $resignation->staff; $pending = $resignation->status === 'pending'; @endphp
<x-ui.page-head :title="__('a2.resignation_of', ['name' => $staff?->displayName() ?? '—'])" :subtitle="__('ui.resignations')" :back="route('hr.resignations.index')">
    @if($pending)
        @can('hr.edit')
            <a href="{{ route('hr.resignations.edit', $resignation) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.staff') => $staff?->displayName(),
    __('a2.designation') => $staff?->designation?->title,
    __('a2.department') => $staff?->department?->name,
    __('ui.intended_last_day') => $resignation->intended_last_day?->format('d M Y'),
    __('ui.reviewed_by') => $resignation->reviewer?->name,
    __('a2.reviewed_at') => $resignation->reviewed_at?->format('d M Y H:i'),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$resignation->status" :label="__('a2.status_'.$resignation->status)" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.reason') }}</dt><dd>{{ $resignation->reason ?: '—' }}</dd></div>
    @if($resignation->review_note)
        <div class="is-wide"><dt>{{ __('a2.review_note') }}</dt><dd>{{ $resignation->review_note }}</dd></div>
    @endif
</x-ui.detail>

@if($pending && ! $resignation->trashed())
    @can('hr.edit')
        <div class="card" id="review">
            <h3 style="margin-top:0">{{ __('a2.review') }}</h3>
            <p class="es-hint">{{ __('a2.resignation_review_hint') }}</p>
            <x-form :action="route('hr.resignations.review', $resignation)" :card="false" :submit="__('ui.approve')">
                <input type="hidden" name="status" value="approved">
                <x-form.textarea name="review_note" :label="__('a2.review_note')" maxlength="255" rows="2" />
                <x-slot:actions>
                    <button type="submit" name="status" value="rejected" class="btn btn-danger" formnovalidate><i class="fa-solid fa-xmark" aria-hidden="true"></i>{{ __('ui.reject') }}</button>
                </x-slot:actions>
            </x-form>
        </div>
    @endcan
@endif
@endsection
