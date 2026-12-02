@extends('layouts.admin')
@section('title', __('ui.student_fines'))

@section('content')
@php($st = $fine->status())
<x-ui.page-head :title="$fine->student?->full_name ?? '—'" :subtitle="$fine->receipt_no" :back="route('fees.fines.index')">
    @if($st === 'pending')
        @can('fees.fines.manage')
            <a href="{{ route('fees.fines.edit', $fine) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
    @if($st === 'collected')
        <a href="{{ route('fees.fines.receipt', $fine) }}" class="btn"><i class="fa-solid fa-receipt" aria-hidden="true"></i>{{ __('ui.receipt') }}</a>
    @endif
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.student') => $fine->studentLabel(),
    __('ui.reason') => $fine->reason,
    __('p12.reference_name') => $fine->reference_name,
    __('ui.amount') => number_format((float) $fine->amount, 2),
    __('a4.fine_date') => $fine->fine_date?->format('d M Y'),
    __('a4.imposed_by') => $fine->imposedBy?->name,
    __('a4.collected_on') => $fine->collected_at?->format('d M Y, h:i A'),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :tone="['collected' => 'success', 'waived' => 'muted', 'pending' => 'warning'][$st]" :label="__('a4.st_'.$st)" /></dd></div>
    @if($fine->waive_reason)
        <div class="is-wide"><dt>{{ __('a4.waive_reason') }}</dt><dd>{{ $fine->waive_reason }}</dd></div>
        @if($fine->waive_reference_name)
            <div><dt>{{ __('p12.waive_reference_name') }}</dt><dd>{{ $fine->waive_reference_name }}</dd></div>
        @endif
        @if($fine->waivedBy)
            <div><dt>{{ __('p12.waived_by') }}</dt><dd>{{ $fine->waivedBy->name }}@if($fine->waived_at) · {{ $fine->waived_at->format('d M Y, h:i A') }}@endif</dd></div>
        @endif
    @endif
</x-ui.detail>

@if($st === 'pending')
    @can('fees.collect')
        <div class="card">
            <h3 style="margin-top:0">{{ __('ui.collect') }}</h3>
            <x-form :card="false" :grid="false" :action="route('fees.fines.collect', $fine)" :submit="__('ui.collect')"
                    :confirm="__('a4.fine_collect_q', ['amount' => number_format((float) $fine->amount, 2)])" />
        </div>
    @endcan
    @can('fees.fines.manage')
        <div class="card" id="waive">
            <h3 style="margin-top:0">{{ __('a4.waive') }}</h3>
            <p class="ui-cell-sub" style="margin:0 0 .75rem">{{ __('a4.waive_hint') }}</p>
            <x-form :card="false" :action="route('fees.fines.waive', $fine)" :submit="__('a4.waive')">
                <x-form.input name="reason" :label="__('ui.reason')" required maxlength="255" col="6" />
                <x-form.input name="reference_name" :label="__('p12.waive_reference_name')" maxlength="150"
                              :hint="__('p12.reference_hint')" col="6" />
            </x-form>
        </div>
    @endcan
@endif
@endsection
