@extends('layouts.admin')
@section('title', __('ui.salary_templates'))

@section('content')
<x-ui.page-head :title="($template->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.salary_templates')" :back="route('payroll.templates.index')" />

<x-form :action="$template->exists ? route('payroll.templates.update', $template) : route('payroll.templates.store')"
        :method="$template->exists ? 'PUT' : 'POST'" :model="$template" :cancel="route('payroll.templates.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="basic_salary" :label="__('ui.basic_salary')" type="number" step="0.01" min="0.01" max="9999999.99" required col="3"
                  :value="$template->exists ? $template->basic_salary : null" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="3" :checked="$template->exists ? $template->is_active : true" />
</x-form>

@if($template->exists)
    <div class="card">
        <h2 style="margin:0 0 .75rem">{{ __('a3.components') }}</h2>
        <x-ui.detail :items="[
            __('ui.basic_salary') => number_format($totals['basic'], 2),
            __('ui.earnings') => number_format($totals['earnings'], 2),
            __('ui.deductions') => number_format($totals['deductions'], 2),
            __('ui.gross') => number_format($totals['gross'], 2),
            __('ui.net_pay') => number_format($totals['net'], 2),
        ]" />
    </div>

    <x-ui.table :title="__('a3.components')">
        <x-slot:head>
            <th>{{ __('ui.name') }}</th>
            <th>{{ __('a3.type') }}</th>
            <th>{{ __('a3.calc') }}</th>
            <th class="col-num">{{ __('a3.value') }}</th>
            <th class="col-num">{{ __('a3.resolved') }}</th>
            <th class="col-actions">{{ __('ui.actions') }}</th>
        </x-slot:head>
        @foreach($template->components as $c)
            <x-ui.tr :loop="$loop" :row="$c">
                <td><div class="ui-cell-title">{{ $c->name }}</div></td>
                <td><x-ui.badge :tone="$c->type === 'earning' ? 'success' : 'warning'" :label="$c->type === 'earning' ? __('ui.earning') : __('ui.deduction')" /></td>
                <td>{{ $c->calc_type === 'percent' ? __('ui.percent') : __('ui.fixed') }}</td>
                <td class="col-num">{{ $c->calc_type === 'percent' ? $c->value.'%' : number_format($c->value, 2) }}</td>
                <td class="col-num">{{ number_format($c->resolve($template->basic_salary), 2) }}</td>
                <td class="ui-actions-cell">
                    <x-ui.row-actions :delete="route('payroll.templates.components.remove', $c)" delete-can="payroll.edit" :name="$c->name" />
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>

    @can('payroll.edit')
        <h2 style="margin:1.25rem 0 .25rem">{{ __('ui.add_component') }}</h2>
        <x-form :action="route('payroll.templates.components.add', $template)" :submit="__('ui.add_component')">
            {{-- Its own field names (component_name): the template form above has a `name` too, and a
                 rejected component must not refill the template's name when the page comes back. --}}
            <x-form.input name="component_name" :label="__('ui.name')" required maxlength="150" col="4" />
            <x-form.select name="type" :label="__('a3.type')" :blank="false" required col="2"
                           :options="['earning' => __('ui.earning'), 'deduction' => __('ui.deduction')]" />
            <x-form.select name="calc_type" :label="__('a3.calc')" :blank="false" required col="3"
                           :options="['fixed' => __('ui.fixed'), 'percent' => __('ui.percent')]" />
            <x-form.input name="value" :label="__('a3.value')" type="number" step="0.01" min="0.01" max="9999999.99" required col="3"
                          :hint="__('a3.value_hint')" />
        </x-form>
    @endcan
@endif
@endsection
