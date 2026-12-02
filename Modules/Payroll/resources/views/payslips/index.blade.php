@extends('layouts.admin')
@section('title', __('ui.payslips'))

@section('content')
<x-ui.page-head :title="__('ui.payslips')">
    <a href="{{ route('payroll.payslips.bankAdvice', ['period' => $period ?? '']) }}" class="btn btn-ghost"><i class="fa-solid fa-building-columns" aria-hidden="true"></i>{{ __('ui.bank_advice') }}</a>
    <x-ui.btn-add :href="route('payroll.generate.create')" :label="__('ui.generate_payroll')" icon="fa-gears" can="payroll.generate" />
    {{-- Print everything the filters below match (deleted payslips never print; capped). Hidden on the Trash tab. --}}
    @unless(request()->boolean('trashed'))
        @can('payroll.view')
            <form method="GET" action="{{ route('payroll.payslips.print') }}" target="_blank" data-turbo="false" data-no-guard
                  style="display:inline-flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin:0" title="{{ __('p3.print_cap_hint', ['cap' => \Modules\Payroll\Http\Controllers\PayslipPrintController::CAP]) }}">
                <input type="hidden" name="scope" value="filtered">
                @foreach(\Modules\Payroll\Support\PayslipListFilter::KEYS as $key)
                    @if(request()->filled($key) && is_string(request($key)))<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endif
                @endforeach
                <select name="layout" data-native aria-label="{{ __('p3.layout') }}" style="width:auto;min-width:10.5rem;margin:0">
                    <option value="1">{{ __('p3.layout_1') }}</option>
                    <option value="2">{{ __('p3.layout_2') }}</option>
                </select>
                <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p3.print_all_matching', ['n' => number_format($payslips->total())]) }}</button>
            </form>
        @endcan
    @endunless
</x-ui.page-head>

{{-- The bar is for anyone who can view payslips (to print the ticked ones); Delete / Restore / Pay follow their own permissions. --}}
<x-ui.table :paginator="$payslips" search trash :selectable="! request()->boolean('trashed') || auth()->user()?->can('payroll.delete')"
            :bulk="route('payroll.payslips.bulk')" :bulk-can="['payroll.view', 'payroll.edit', 'payroll.delete']" bulk-delete-can="payroll.delete">
    <x-slot:filters>
        <x-form.select name="period" :options="$periods" :value="$period" :placeholder="__('ui.period')" />
        <x-form.select name="status" :value="$status" :placeholder="__('ui.status')"
                       :options="['generated' => __('ui.generated'), 'paid' => __('ui.paid')]" />
    </x-slot:filters>

    {{-- Pay the ticked payslips in one go: the same method / bank account for all of them. --}}
    <x-slot:bulkActions>
        @unless(request()->boolean('trashed'))
            @can('payroll.edit')
                <x-form.select name="payment_method" :blank="false" :value="'cash'"
                               :options="['cash' => __('ui.cash'), 'bank' => __('a3.bank')]" />
                <x-form.select name="bank_account_id" :options="$bankAccounts" :placeholder="__('ui.bank_name')" />
                <button class="btn btn-sm" type="submit" formaction="{{ route('payroll.payslips.bulkPay') }}"
                        data-confirm="{{ __('a3.confirm_bulk_pay') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.bulk_pay') }}">
                    <i class="fa-solid fa-money-bill-transfer" aria-hidden="true"></i>{{ __('ui.bulk_pay') }}
                </button>
            @endcan
        @endunless

        {{-- Print the ticked payslips: opens the print page in a new tab (payroll.view, like viewing one). --}}
        @unless(request()->boolean('trashed'))
            @can('payroll.view')
                <select name="layout" data-native aria-label="{{ __('p3.layout') }}" style="width:auto;min-width:10.5rem;margin:0">
                    <option value="1">{{ __('p3.layout_1') }}</option>
                    <option value="2">{{ __('p3.layout_2') }}</option>
                </select>
                <button class="btn btn-sm" type="submit" formaction="{{ route('payroll.payslips.print') }}" formtarget="_blank" data-turbo="false">
                    <i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p3.print_payslips') }}
                </button>
            @endcan
        @endunless
    </x-slot:bulkActions>

    <x-slot:head>
        <th>{{ __('ui.period') }}</th>
        <th>{{ __('ui.staff') }}</th>
        <th class="col-num">{{ __('ui.basic_salary') }}</th>
        <th class="col-num">{{ __('ui.deductions') }}</th>
        <th class="col-num">{{ __('ui.net_pay') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($payslips as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td><div class="ui-cell-title">{{ $p->period }}</div></td>
            <td>{{ $p->staff?->displayName() ?? '—' }}</td>
            <td class="col-num">{{ number_format($p->basic_salary, 2) }}</td>
            <td class="col-num">{{ number_format($p->total_deductions, 2) }}</td>
            <td class="col-num">{{ number_format($p->net_pay, 2) }}</td>
            <td><x-ui.badge :status="$p->status" :label="$p->status === 'paid' ? __('ui.paid') : __('ui.generated')" /></td>
            <td class="ui-actions-cell">
                {{-- A paid payslip is a money row (its advance recovery and expense are booked): View and Edit-note only. --}}
                <x-ui.row-actions
                    :view="route('payroll.payslips.show', $p)" view-can="payroll.view"
                    :edit="route('payroll.payslips.edit', $p)" edit-can="payroll.edit"
                    :delete="$p->isPaid() ? null : route('payroll.payslips.destroy', $p)" delete-can="payroll.delete"
                    :restore="route('payroll.payslips.restore', $p->id)"
                    :force="route('payroll.payslips.force', $p->id)"
                    :trashed="$p->trashed()" :name="($p->staff?->displayName() ?? '').' — '.$p->period" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
