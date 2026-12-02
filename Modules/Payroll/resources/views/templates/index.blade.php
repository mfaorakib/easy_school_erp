@extends('layouts.admin')
@section('title', __('ui.salary_templates'))

@section('content')
<x-ui.page-head :title="__('ui.salary_templates')">
    <x-ui.btn-add :href="route('payroll.templates.create')" can="payroll.create" />
</x-ui.page-head>

<x-ui.table :paginator="$templates" search trash selectable
            :bulk="route('payroll.templates.bulk')" bulk-can="payroll.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.basic_salary') }}</th>
        <th class="col-num">{{ __('a3.components') }}</th>
        <th class="col-num">{{ __('ui.gross') }}</th>
        <th class="col-num">{{ __('ui.net_pay') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($templates as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div></td>
            <td class="col-num">{{ number_format($t->basic_salary, 2) }}</td>
            <td class="col-num">{{ $t->components_count }}</td>
            <td class="col-num">{{ number_format($totals[$t->id]['gross'], 2) }}</td>
            <td class="col-num"><x-ui.badge :tone="$totals[$t->id]['net'] < 0 ? 'danger' : 'info'" :label="number_format($totals[$t->id]['net'], 2)" /></td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('payroll.templates.show', $t)" view-can="payroll.view"
                    :edit="route('payroll.templates.edit', $t)" edit-can="payroll.edit"
                    :delete="route('payroll.templates.destroy', $t)" delete-can="payroll.delete"
                    :restore="route('payroll.templates.restore', $t->id)"
                    :force="route('payroll.templates.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
