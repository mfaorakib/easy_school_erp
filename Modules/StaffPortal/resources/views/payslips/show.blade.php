@extends('staffportal::layouts.portal')

@section('title', __('ui.payslip').' — '.$payslip->period)

@section('content')
    <x-gp::page-header :title="__('ui.payslip').' — '.$payslip->period" :back="route('staffportal.payslips.index')" :back-label="__('ui.my_payslips')">
        <x-slot:actions>
            <x-gp::badge :tone="$payslip->isPaid() ? 'success' : 'warning'" :dot="true">{{ $payslip->isPaid() ? __('ui.paid') : __('ui.generated') }}</x-gp::badge>
        </x-slot:actions>
    </x-gp::page-header>

    <div class="grid-stats">
        <x-gp::stat :label="__('ui.basic_salary')" :value="number_format((float) $payslip->basic_salary, 2)" icon="wallet" tone="info"/>
        <x-gp::stat :label="__('ui.net_pay')" :value="number_format((float) $payslip->net_pay, 2)" icon="money-check-dollar" tone="success"
                    :hint="(float) $payslip->advance_deduction > 0 ? __('ui.payable_amount').': '.number_format($payslip->payableAmount(), 2) : null"/>
    </div>

    <x-gp::card :title="__('ui.earnings')">
        @if($payslip->earnings->isEmpty())
            <x-gp::empty-state icon="inbox" :text="__('ui.no_records')"/>
        @else
            <dl class="kv">
                @foreach($payslip->earnings as $item)
                    <div class="kv-row"><dt>{{ $item->name }}</dt><dd class="num">{{ number_format((float) $item->amount, 2) }}</dd></div>
                @endforeach
                <div class="kv-row total"><dt>{{ __('ui.gross') }} {{ __('ui.earnings') }}</dt><dd class="num">{{ number_format((float) $payslip->gross_earnings, 2) }}</dd></div>
            </dl>
        @endif
    </x-gp::card>

    <x-gp::card :title="__('ui.deductions')">
        @if($payslip->deductions->isEmpty())
            <x-gp::empty-state icon="inbox" :text="__('ui.no_records')"/>
        @else
            <dl class="kv">
                @foreach($payslip->deductions as $item)
                    <div class="kv-row"><dt>{{ $item->name }}</dt><dd class="num">{{ number_format((float) $item->amount, 2) }}</dd></div>
                @endforeach
                <div class="kv-row total"><dt>{{ __('ui.deductions') }}</dt><dd class="num">{{ number_format((float) $payslip->total_deductions, 2) }}</dd></div>
            </dl>
        @endif
    </x-gp::card>

    @if((float) $payslip->advance_deduction > 0 || $payslip->isPaid())
        <x-gp::card>
            <dl class="kv">
                @if((float) $payslip->advance_deduction > 0)
                    <div class="kv-row"><dt>{{ __('ui.advance_deduction') }}</dt><dd class="num">-{{ number_format((float) $payslip->advance_deduction, 2) }}</dd></div>
                    <div class="kv-row total"><dt>{{ __('ui.payable_amount') }}</dt><dd class="num">{{ number_format($payslip->payableAmount(), 2) }}</dd></div>
                @endif
                @if($payslip->isPaid())
                    <div class="kv-row"><dt>{{ __('ui.payment_method') }}</dt><dd>{{ $payslip->payment_method ?? '—' }}</dd></div>
                    <div class="kv-row"><dt>{{ __('ui.date') }}</dt><dd>{{ optional($payslip->paid_on)->format('d M Y') ?? '—' }}</dd></div>
                    @if($payslip->bankAccount)
                        <div class="kv-row"><dt>{{ __('ui.bank_name') }}</dt><dd>{{ $payslip->bankAccount->label() }}</dd></div>
                    @endif
                @endif
            </dl>
        </x-gp::card>
    @endif
@endsection
