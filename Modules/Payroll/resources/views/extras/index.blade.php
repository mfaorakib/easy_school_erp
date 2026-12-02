@extends('layouts.admin')
@section('title', __('p8.extra_duties'))

@section('content')
@php
    $sum = fn ($s) => (float) ($totals->get($s)?->total ?? 0);
    $filters = array_filter(request()->only(['staff_id', 'kind', 'status', 'from', 'to', 'q']));
@endphp
<x-ui.page-head :title="__('p8.extra_duties')" :subtitle="__('p8.extra_duties_sub')">
    <a href="{{ route('payroll.extras.report', array_filter(request()->only(['from', 'to']))) }}" class="btn btn-ghost"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('p8.extra_report') }}</a>
    @can('payroll.edit')
        <a href="{{ route('payroll.extra-rates.edit') }}" class="btn btn-ghost"><i class="fa-solid fa-coins" aria-hidden="true"></i>{{ __('p8.extra_rates') }}</a>
    @endcan
    @include('partials.export-menu', ['route' => 'payroll.extras.export', 'params' => $filters])
    <x-ui.btn-add :href="route('payroll.extras.create')" :label="__('p8.add_extra')" can="payroll.create" />
</x-ui.page-head>

{{-- What the current filters add up to. --}}
<div class="card" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;gap:1.5rem">
    <div><div class="ui-cell-sub">{{ __('p8.status_pending') }}</div><strong>{{ number_format($sum('pending'), 2) }}</strong></div>
    <div><div class="ui-cell-sub">{{ __('p8.status_in_payslip') }}</div><strong>{{ number_format($sum('in_payslip'), 2) }}</strong></div>
    <div><div class="ui-cell-sub">{{ __('p8.status_paid') }}</div><strong>{{ number_format($sum('paid'), 2) }}</strong></div>
</div>

<x-ui.table :paginator="$extras" search trash selectable :bulk="route('payroll.extras.bulk')" bulk-can="payroll.delete">
    <x-slot:filters>
        <x-form.select name="staff_id" :options="$staffOptions" :value="request('staff_id')" :placeholder="__('p8.all_staff')" />
        <x-form.select name="kind" :options="$kinds" :value="request('kind')" :placeholder="__('p8.all_kinds')" />
        <x-form.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('p8.all_statuses')" />
        <x-form.input type="date" name="from" :value="request('from')" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="request('to')" :aria-label="__('ui.to')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('p8.kind') }}</th>
        <th class="col-num">{{ __('ui.quantity') }} × {{ __('p8.rate') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($extras as $e)
        <x-ui.tr :loop="$loop" :row="$e">
            <td>
                <div class="ui-cell-title">{{ $e->pay_date?->format('d M Y') }}</div>
                @if($e->paid_on)<div class="ui-cell-sub">{{ __('p8.paid_on') }} {{ $e->paid_on->format('d M Y') }}</div>@endif
            </td>
            <td>{{ $e->staff?->full_name ?? '—' }}</td>
            <td>
                <div class="ui-cell-title">{{ __('p8.kind_'.$e->kind) }}</div>
                <div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($e->description, 50) }}</div>
            </td>
            <td class="col-num">{{ rtrim(rtrim(number_format((float) $e->quantity, 2, '.', ''), '0'), '.') }} × {{ number_format($e->rate, 2) }}</td>
            <td class="col-num">{{ number_format($e->amount, 2) }}</td>
            <td>
                <x-ui.badge :status="$e->status" :label="__('p8.status_'.$e->status)" />
                @if($e->flag_note)<x-ui.badge tone="danger" :label="__('p8.flagged')" title="{{ $e->flag_note }}" />@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('payroll.extras.show', $e)" view-can="payroll.view"
                    :edit="$e->isEditable() ? route('payroll.extras.edit', $e) : null" edit-can="payroll.edit"
                    :delete="in_array($e->status, ['pending', 'cancelled'], true) ? route('payroll.extras.destroy', $e) : null" delete-can="payroll.delete"
                    :restore="route('payroll.extras.restore', $e->id)"
                    :force="route('payroll.extras.force', $e->id)"
                    :trashed="$e->trashed()" :name="($e->staff?->full_name ?? '').' — '.number_format($e->amount, 2)">
                    @if($e->isPending() && ! $e->trashed())
                        @can('payroll.edit')
                            <a href="{{ route('payroll.extras.show', $e) }}#pay" class="ui-act is-extra" title="{{ __('p8.pay_now') }}" aria-label="{{ __('p8.pay_now') }}"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i><span>{{ __('p8.pay_now') }}</span></a>
                            @if($slips->has($e->staff_id.'|'.$e->pay_date->format('Y-m')))
                                <form method="POST" action="{{ route('payroll.extras.toPayslip', $e) }}" data-confirm="{{ __('p8.confirm_to_payslip') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p8.add_to_payslip') }}">
                                    @csrf
                                    <button type="submit" class="ui-act is-extra" title="{{ __('p8.add_to_payslip') }}" aria-label="{{ __('p8.add_to_payslip') }}"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i><span>{{ __('p8.add_to_payslip') }}</span></button>
                                </form>
                            @endif
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
