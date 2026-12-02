@extends('guardianportal::layouts.portal')

@section('title', __('ui.receipt'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <div class="receipt">
        <a href="{{ route('portal.payments.index') }}" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>{{ __('ui.payment_history') }}</a>

        <x-gp::card style="margin-top:.4rem">
            <div class="receipt-head">
                <x-gp::badge tone="success" :dot="true">{{ __('ui.receipt') }} · {{ $payment->receipt_no }}</x-gp::badge>
                <h1 class="sr-only">{{ __('ui.receipt') }} {{ $payment->receipt_no }}</h1>
                <div class="receipt-amount num">{{ F::money($payment->amount + $payment->fine) }}</div>
                <div class="muted">{{ F::date($payment->paid_on) }}</div>
            </div>

            <dl class="kv">
                <div class="kv-row"><dt>{{ __('ui.name') }}</dt><dd>{{ $payment->assignment->student->full_name ?? '—' }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.gp_fee') }}</dt><dd>{{ $payment->assignment->master->type->name ?? '—' }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.amount') }}</dt><dd class="num">{{ F::money($payment->amount) }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.gp_fine') }}</dt><dd class="num">{{ F::money($payment->fine) }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.discount') }}</dt><dd class="num">{{ F::money($payment->discount) }}</dd></div>
                <div class="kv-row total"><dt>{{ __('ui.gp_total_collected') }}</dt><dd class="num">{{ F::money($payment->amount + $payment->fine) }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.method') }}</dt><dd>{{ $payment->method }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.transaction_reference') }}</dt><dd>{{ $payment->reference ?? '—' }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.date') }}</dt><dd>{{ F::date($payment->paid_on) }}</dd></div>
            </dl>

            <div class="form-actions no-print" style="margin-top:1.2rem">
                <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</button>
                <x-gp::button variant="ghost" :href="route('portal.payments.index')">{{ __('ui.back') }}</x-gp::button>
            </div>
        </x-gp::card>
    </div>
@endsection
