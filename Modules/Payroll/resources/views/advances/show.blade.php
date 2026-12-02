@extends('layouts.admin')
@section('title', __('ui.salary_advances'))

@section('content')
<x-ui.page-head :title="($advance->staff?->displayName() ?? '—').' — '.number_format($advance->amount, 2)" :subtitle="__('ui.salary_advances')" :back="route('payroll.advances.index')">
    @can('payroll.edit')
        <a href="{{ route('payroll.advances.edit', $advance) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.staff') => $advance->staff?->displayName(),
    __('ui.amount') => number_format($advance->amount, 2),
    __('ui.recovered') => number_format($advance->recovered_amount, 2),
    __('ui.outstanding') => number_format($advance->outstandingAmount(), 2),
    __('a3.requested_on') => $advance->requested_at?->format('d M Y'),
    __('a3.advance_limit') => $limit !== null ? number_format($limit, 2) : null,
    __('a3.owed_now') => number_format($owed, 2),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$advance->status" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.reason') }}</dt><dd>{{ $advance->reason ?: '—' }}</dd></div>
    @if($advance->reviewed_at)
        <div><dt>{{ __('ui.reviewed_by') }}</dt><dd>{{ $advance->reviewer?->name ?: '—' }} · {{ $advance->reviewed_at->format('d M Y') }}</dd></div>
        <div class="is-wide"><dt>{{ __('a3.review_note') }}</dt><dd>{{ $advance->review_note ?: '—' }}</dd></div>
    @endif
</x-ui.detail>

@if($advance->status === 'pending')
    @can('payroll.edit')
        <h2 style="margin:1.25rem 0 .25rem">{{ __('ui.review') }}</h2>
        <x-form :action="route('payroll.advances.review', $advance)" :cancel="route('payroll.advances.index')" :submit="__('ui.submit')">
            <x-form.radio name="status" :label="__('ui.status')" required :value="'approved'"
                          :options="['approved' => __('ui.approve'), 'rejected' => __('ui.reject')]" />
            <x-form.input name="review_note" :label="__('a3.review_note')" maxlength="255" />
        </x-form>
    @endcan
@endif
@endsection
