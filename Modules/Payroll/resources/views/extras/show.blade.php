@extends('layouts.admin')
@section('title', __('p8.extra_duties'))

@section('content')
<x-ui.page-head :title="($extra->staff?->full_name ?? '—').' — '.__('p8.kind_'.$extra->kind)"
                :subtitle="$extra->pay_date?->format('d M Y')" :back="route('payroll.extras.index')">
    <a href="{{ route('payroll.extras.statement', ['staff' => $extra->staff_id]) }}" class="btn btn-ghost" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p8.statement') }}</a>
    @can('payroll.edit')
        @if($extra->isEditable())
            <a href="{{ route('payroll.extras.edit', $extra) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endif
    @endcan
</x-ui.page-head>

@if($extra->flag_note)
    <div class="card" role="alert" style="border-inline-start:4px solid #dc2626;margin-bottom:1rem">
        <strong><i class="fa-solid fa-flag" aria-hidden="true"></i> {{ __('p8.flagged') }}</strong>
        <div>{{ $extra->flag_note }}</div>
    </div>
@endif

<x-ui.detail>
    <div><dt>{{ __('ui.staff') }}</dt><dd>{{ $extra->staff?->full_name ?? '—' }}@if($extra->staff?->designation) <span class="ui-cell-sub">{{ $extra->staff->designation->title }}</span>@endif</dd></div>
    <div><dt>{{ __('p8.kind') }}</dt><dd>{{ $kinds[$extra->kind] ?? $extra->kind }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $extra->pay_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$extra->status" :label="__('p8.status_'.$extra->status)" /></dd></div>
    <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ rtrim(rtrim(number_format((float) $extra->quantity, 2, '.', ''), '0'), '.') }}</dd></div>
    <div><dt>{{ __('p8.rate') }}</dt><dd>{{ number_format($extra->rate, 2) }}</dd></div>
    <div><dt>{{ __('ui.amount') }}</dt><dd><strong>{{ number_format($extra->amount, 2) }}</strong>@if($extra->amount_overridden) <span class="ui-cell-sub">{{ __('p8.amount_overridden') }}: {{ $extra->override_reason }}</span>@endif</dd></div>
    <div><dt>{{ __('p8.source') }}</dt><dd>{{ $source ?? __('p8.entered_by_hand') }}</dd></div>
    <div><dt>{{ __('ui.payslip') }}</dt><dd>
        @if($extra->payslip)<a href="{{ route('payroll.payslips.show', $extra->payslip) }}">{{ $extra->payslip->period }}</a>@else — @endif
    </dd></div>
    <div><dt>{{ __('p8.paid_on') }}</dt><dd>{{ $extra->paid_on?->format('d M Y') ?? '—' }}@if($extra->method) <span class="ui-cell-sub">{{ ['cash' => __('ui.cash'), 'bank' => __('a3.bank'), 'cheque' => __('a3.cheque')][$extra->method] ?? $extra->method }}</span>@endif</dd></div>
    <div><dt>{{ __('p8.recorded_by') }}</dt><dd>{{ $extra->recorder?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $extra->description ?: '—' }}</dd></div>
    @if($extra->cancel_reason)
        <div class="is-wide"><dt>{{ __('p8.cancel_reason') }}</dt><dd>{{ $extra->cancel_reason }}</dd></div>
    @endif
</x-ui.detail>

@can('payroll.edit')
    @unless($extra->trashed())
        @if($extra->isPending())
            <div class="card" id="pay" style="margin-top:1rem">
                <h2 style="margin:0 0 .25rem;font-size:1.05rem">{{ __('p8.pay_now') }}</h2>
                <p class="ui-cell-sub" style="margin:0 0 .5rem">{{ __('p8.pay_now_hint') }}</p>
                <x-form :card="false" :action="route('payroll.extras.pay', $extra)" :submit="__('p8.pay_now')"
                        :confirm="__('p8.confirm_pay_now', ['amount' => number_format($extra->amount, 2)])">
                    <x-form.select name="payment_method" :label="__('ui.payment_method')" :blank="false" required col="4" :value="'cash'"
                                   :options="['cash' => __('ui.cash'), 'bank' => __('a3.bank'), 'cheque' => __('a3.cheque')]" />
                    <x-form.select name="bank_account_id" :label="__('ui.bank_name')" :options="$bankAccounts" :placeholder="'— '.__('a3.only_for_bank').' —'" col="5"
                                   :hint="__('a3.bank_required_hint')" />
                    <x-form.input type="date" name="paid_on" :label="__('p8.paid_on')" :value="now()->toDateString()" min="2000-01-01" :max="now()->toDateString()" col="3" />
                </x-form>
                @if($slip)
                    <form method="POST" action="{{ route('payroll.extras.toPayslip', $extra) }}" style="margin-top:.75rem" data-confirm="{{ __('p8.confirm_to_payslip') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p8.add_to_payslip') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>{{ __('p8.add_to_payslip_period', ['period' => $slip->period]) }}</button>
                    </form>
                @else
                    <p class="ui-cell-sub" style="margin-top:.6rem">{{ __('p8.pending_goes_to_payslip', ['period' => $extra->pay_date->format('Y-m')]) }}</p>
                @endif
            </div>
        @endif

        @if($extra->isPending() || $extra->status === 'in_payslip')
            <div class="card" style="margin-top:1rem">
                <h2 style="margin:0 0 .5rem;font-size:1.05rem">{{ __('p8.cancel_extra') }}</h2>
                <x-form :card="false" :action="route('payroll.extras.cancel', $extra)" :submit="__('p8.cancel_extra')"
                        :confirm="__('p8.confirm_cancel_extra')">
                    <x-form.input name="reason" :label="__('p8.cancel_reason')" maxlength="255" col="12" />
                </x-form>
            </div>
        @endif
    @endunless
@endcan
@endsection
