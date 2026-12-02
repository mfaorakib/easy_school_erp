@extends('layouts.admin')
@section('title', __('ui.staff_salaries'))

@section('content')
<x-ui.page-head :title="$assignment->staff?->displayName() ?? '—'" :subtitle="__('ui.staff_salaries')" :back="route('payroll.staff.index')">
    @can('payroll.edit')
        <a href="{{ route('payroll.staff.edit', $assignment) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.staff') => $assignment->staff?->displayName(),
    __('a3.designation') => $assignment->staff?->designation?->title,
    __('ui.template') => $assignment->template?->name,
    __('a3.recorded_basic') => $assignment->staff?->basic_salary > 0 ? number_format($assignment->staff->basic_salary, 2) : null,
    __('ui.gross') => $totals ? number_format($totals['gross'], 2) : null,
    __('ui.net_pay') => $totals ? number_format($totals['net'], 2) : null,
]" />

@if($assignment->template)
    <x-ui.table :title="__('a3.components')">
        <x-slot:head>
            <th>{{ __('ui.name') }}</th>
            <th>{{ __('a3.type') }}</th>
            <th class="col-num">{{ __('a3.resolved') }}</th>
        </x-slot:head>
        @foreach($assignment->template->components as $c)
            <x-ui.tr :loop="$loop" :row="$c">
                <td>{{ $c->name }}</td>
                <td><x-ui.badge :tone="$c->type === 'earning' ? 'success' : 'warning'" :label="$c->type === 'earning' ? __('ui.earning') : __('ui.deduction')" /></td>
                <td class="col-num">{{ number_format($c->resolve($assignment->template->basic_salary), 2) }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
@endsection
