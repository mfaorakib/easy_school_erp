@extends('layouts.admin')
@section('title', __('ui.salary_templates'))

@section('content')
<x-ui.page-head :title="$template->name" :subtitle="__('ui.salary_templates')" :back="route('payroll.templates.index')">
    @can('payroll.edit')
        <a href="{{ route('payroll.templates.edit', $template) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $template->name,
    __('ui.basic_salary') => number_format($totals['basic'], 2),
    __('ui.earnings') => number_format($totals['earnings'], 2),
    __('ui.deductions') => number_format($totals['deductions'], 2),
    __('ui.gross') => number_format($totals['gross'], 2),
    __('ui.net_pay') => number_format($totals['net'], 2),
    __('a3.staff_on_template') => $staffCount,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$template->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :title="__('a3.components')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th>{{ __('a3.calc') }}</th>
        <th class="col-num">{{ __('a3.value') }}</th>
        <th class="col-num">{{ __('a3.resolved') }}</th>
    </x-slot:head>
    @foreach($template->components as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->name }}</div></td>
            <td><x-ui.badge :tone="$c->type === 'earning' ? 'success' : 'warning'" :label="$c->type === 'earning' ? __('ui.earning') : __('ui.deduction')" /></td>
            <td>{{ $c->calc_type === 'percent' ? __('ui.percent') : __('ui.fixed') }}</td>
            <td class="col-num">{{ $c->calc_type === 'percent' ? $c->value.'%' : number_format($c->value, 2) }}</td>
            <td class="col-num">{{ number_format($c->resolve($template->basic_salary), 2) }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
