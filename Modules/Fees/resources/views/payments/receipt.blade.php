@extends('layouts.admin')
@section('title', __('ui.receipt'))

@php
    $template   = $template ?? \Modules\Fees\Models\FeeReceiptTemplate::current();
    $isPreview = $preview ?? false;
@endphp

@section('content')
{{-- The receipt's look and body live in two partials the bulk print page also uses, so they cannot drift. --}}
@include('fees::payments._receipt-style', ['template' => $template])

<div class="no-print">
    <x-ui.page-head :title="__('ui.receipt').' — '.$payment->receipt_no"
                    :back="$isPreview ? null : route('fees.payments.index')">
        @unless($isPreview)
            <a class="btn btn-ghost" href="{{ route('fees.collect.index', ['student_id' => $payment->assignment->student_id]) }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('ui.fee_collect') }}</a>
        @endunless
        <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a4.print') }}</button>
    </x-ui.page-head>
</div>

@include('fees::payments._receipt', ['payment' => $payment, 'template' => $template])

@if(! $isPreview && $payment->exists)
    <div class="no-print">
        @if((float) $payment->refunded_amount > 0 || $payment->refundableAmount() > 0)
            @can('fees.collect')
                <div class="card" style="max-width:min(100%,36rem)">
                    <h3 style="margin-top:0">{{ __('a4.refund') }}</h3>

                    @if((float) $payment->refunded_amount > 0)
                        <p>{{ __('a4.refunded_so_far') }}: <strong>{{ number_format($payment->refunded_amount, 2) }}</strong></p>
                    @endif

                    @if($payment->isFullyRefunded())
                        <x-ui.badge tone="muted" :label="__('a4.fully_refunded')" />
                    @else
                        <x-form :card="false" :action="route('fees.payments.refund', $payment)" :submit="__('a4.refund')">
                            <x-form.input name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="0.01"
                                          :max="$payment->refundableAmount()" :placeholder="__('a4.max').': '.number_format($payment->refundableAmount(), 2)" col="5" />
                            <x-form.input name="reason" :label="__('ui.reason')" required maxlength="255" col="7" />
                        </x-form>
                    @endif
                </div>
            @endcan
        @endif

        @can('fees.void')
            @if((float) $payment->refunded_amount <= 0)
                <div class="card" style="max-width:min(100%,36rem)">
                    <h3 style="margin-top:0">{{ __('a4.void_payment') }}</h3>
                    <p class="ui-cell-sub" style="margin:0 0 .75rem">{{ __('a4.void_payment_hint') }}</p>
                    <x-form :card="false" :action="route('fees.payments.destroy', $payment)" method="DELETE" :submit="__('a4.void_payment')"
                            :confirm="__('a4.void_payment_confirm', ['name' => $payment->receipt_no])">
                        <x-form.input name="reason" :label="__('ui.reason')" required maxlength="255" />
                    </x-form>
                </div>
            @endif
        @endcan
    </div>
@endif
@endsection
