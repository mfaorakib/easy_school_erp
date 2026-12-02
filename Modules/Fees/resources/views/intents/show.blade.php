@extends('layouts.admin')
@section('title', __('ui.confirm_payment'))

@section('content')
<x-ui.page-head :title="'#'.$intent->id.' — '.number_format((float) $intent->amount, 2)" :subtitle="__('ui.confirm_payment')" :back="route('fees.intents.index')" />

<x-ui.detail :items="[
    __('ui.student') => $intent->assignment?->student?->full_name,
    __('a4.fee') => $intent->assignment?->master?->type?->name,
    __('ui.amount') => number_format((float) $intent->amount, 2),
    __('a4.pay_method') => $intent->method?->name,
    __('ui.transaction_reference') => $intent->gateway_reference,
    __('a4.started_by') => $intent->initiator?->name,
    __('ui.date') => $intent->created_at?->format('d M Y, h:i A'),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$intent->status" /></dd></div>
    @if($intent->failure_reason)
        <div class="is-wide"><dt>{{ __('ui.reason') }}</dt><dd>{{ $intent->failure_reason }}</dd></div>
    @endif
    @if($intent->payment)
        <div><dt>{{ __('ui.receipt') }}</dt><dd><a href="{{ route('fees.payments.receipt', $intent->payment) }}">{{ $intent->payment->receipt_no }}</a></dd></div>
    @endif
</x-ui.detail>

@if($intent->isPending())
    @can('fees.intents.confirm')
        <div class="card">
            <h3 style="margin-top:0">{{ __('ui.confirm_payment') }}</h3>
            @if(blank($intent->gateway_reference) && \Modules\Fees\Support\PaymentChannel::needsReference($intent->method?->name))
                <p class="ui-cell-sub">{{ __('a4.intent_no_reference') }}</p>
            @else
                <x-form :card="false" :action="route('fees.intents.confirm', $intent)" :submit="__('ui.confirm_payment')"
                        :confirm="__('a4.intent_confirm_q', ['amount' => number_format((float) $intent->amount, 2)])" :grid="false" />
            @endif
        </div>

        <div class="card" id="reject">
            <h3 style="margin-top:0">{{ __('ui.reject') }}</h3>
            <x-form :card="false" :action="route('fees.intents.reject', $intent)" :submit="__('ui.reject')">
                <x-form.input name="reason" :label="__('ui.reason')" required maxlength="255" />
            </x-form>
        </div>
    @endcan
@endif
@endsection
