@extends('layouts.admin')
@section('title', __('ui.summary'))

@section('content')
<x-ui.page-head :title="__('ui.summary')" />

<x-form method="GET" :action="route('payroll.summary')" :submit="__('ui.summary')">
    @if($periods->isNotEmpty())
        <x-form.select name="period" :label="__('ui.period')" :options="$periods->mapWithKeys(fn ($p) => [$p => $p])->all()" :value="$period" :blank="false" col="4" />
    @else
        <x-form.input name="period" type="month" :label="__('ui.period')" :value="$period" col="4" />
    @endif
</x-form>

<x-ui.detail :items="[
    __('a3.payslips_count') => $data['count'],
    __('ui.gross') => number_format($data['gross'], 2),
    __('ui.deductions') => number_format($data['deductions'], 2),
    __('ui.net_pay') => number_format($data['net'], 2),
    __('ui.paid') => number_format($data['paid'], 2),
    __('ui.unpaid') => number_format($data['unpaid'], 2),
]" />

<x-ui.table :paginator="$payslips" search>
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th class="col-num">{{ __('ui.gross') }}</th>
        <th class="col-num">{{ __('ui.deductions') }}</th>
        <th class="col-num">{{ __('ui.net_pay') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($payslips as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td>{{ $p->staff?->displayName() ?? '—' }}</td>
            <td class="col-num">{{ number_format($p->gross_earnings, 2) }}</td>
            <td class="col-num">{{ number_format($p->total_deductions, 2) }}</td>
            <td class="col-num">{{ number_format($p->net_pay, 2) }}</td>
            <td><x-ui.badge :status="$p->status" :label="$p->status === 'paid' ? __('ui.paid') : __('ui.generated')" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('payroll.payslips.show', $p)" view-can="payroll.view" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
