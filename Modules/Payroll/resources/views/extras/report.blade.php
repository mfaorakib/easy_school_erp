@extends('layouts.admin')
@section('title', __('p8.extra_report'))

@section('content')
@php $keep = array_filter(['from' => $from, 'to' => $to, 'staff_id' => request('staff_id')]); @endphp
<style>@media print{.ui-head-actions,.ui-back,.ui-toolbar,.ui-table-foot,.sidebar,header,.topbar,.no-print{display:none !important}}</style>

<x-ui.page-head :title="__('p8.extra_report')" :subtitle="__('p8.extra_report_sub')" :back="route('payroll.extras.index')">
    <button type="button" class="btn btn-ghost" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</button>
    @include('partials.export-menu', ['route' => 'payroll.extras.report.export', 'params' => $keep])
</x-ui.page-head>

{{-- The period: reloads the report. --}}
<form method="GET" action="{{ route('payroll.extras.report') }}" class="card no-print" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:end" data-auto-submit>
    <div class="es-field"><label for="r-from">{{ __('ui.from') }}</label><input id="r-from" type="date" name="from" value="{{ $from }}"></div>
    <div class="es-field"><label for="r-to">{{ __('ui.to') }}</label><input id="r-to" type="date" name="to" value="{{ $to }}"></div>
    <button class="btn btn-sm" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>{{ __('kit.search') }}</button>
</form>

<div class="card" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;gap:1.5rem">
    <div><div class="ui-cell-sub">{{ __('ui.total') }}</div><strong>{{ number_format((float) $totals->total, 2) }}</strong></div>
    <div><div class="ui-cell-sub">{{ __('p8.status_pending') }}</div><strong>{{ number_format((float) $totals->pending, 2) }}</strong></div>
    <div><div class="ui-cell-sub">{{ __('p8.status_in_payslip') }}</div><strong>{{ number_format((float) $totals->in_payslip, 2) }}</strong></div>
    <div><div class="ui-cell-sub">{{ __('p8.status_paid') }}</div><strong>{{ number_format((float) $totals->paid, 2) }}</strong></div>
</div>

<x-ui.table :paginator="$rows">
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th class="col-num">{{ __('p8.kind_exam_duty') }}</th>
        <th class="col-num">{{ __('p8.kind_proxy_class') }}</th>
        <th class="col-num">{{ __('p8.kind_notebook_check') }}</th>
        <th class="col-num">{{ __('p8.col_other_kinds') }}</th>
        <th class="col-num">{{ __('ui.total') }}</th>
        <th class="col-num">{{ __('p8.status_pending') }}</th>
        <th class="col-num">{{ __('p8.status_paid') }}</th>
        <th class="col-actions no-print">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $staff->get($r->staff_id)?->full_name ?? '#'.$r->staff_id }}</div>
                <div class="ui-cell-sub">{{ __('p8.n_entries', ['n' => (int) $r->n]) }}</div>
            </td>
            <td class="col-num">{{ number_format((float) $r->exam_duty, 2) }}</td>
            <td class="col-num">{{ number_format((float) $r->proxy_class, 2) }}</td>
            <td class="col-num">{{ number_format((float) $r->notebook_check, 2) }}</td>
            <td class="col-num">{{ number_format((float) $r->other_kinds, 2) }}</td>
            <td class="col-num"><strong>{{ number_format((float) $r->total, 2) }}</strong></td>
            <td class="col-num">{{ number_format((float) $r->pending + (float) $r->in_payslip, 2) }}</td>
            <td class="col-num">{{ number_format((float) $r->paid, 2) }}</td>
            <td class="ui-actions-cell no-print">
                <div class="ui-actions">
                    <a href="{{ route('payroll.extras.index', ['staff_id' => $r->staff_id] + $keep) }}" class="ui-act is-view" title="{{ __('ui.view') }}" aria-label="{{ __('ui.view') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view') }}</span></a>
                    <a href="{{ route('payroll.extras.statement', ['staff' => $r->staff_id] + $keep) }}" class="ui-act is-extra" target="_blank" title="{{ __('p8.statement') }}" aria-label="{{ __('p8.statement') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('p8.statement') }}</span></a>
                </div>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
