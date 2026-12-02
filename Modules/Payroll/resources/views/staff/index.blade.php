@extends('layouts.admin')
@section('title', __('ui.staff_salaries'))

@section('content')
<x-ui.page-head :title="__('ui.staff_salaries')">
    <a href="{{ route('payroll.generate.create') }}" class="btn btn-ghost"><i class="fa-solid fa-gears" aria-hidden="true"></i>{{ __('ui.generate_payroll') }}</a>
    <x-ui.btn-add :href="route('payroll.staff.create')" :label="__('a3.assign_template')" can="payroll.create" />
</x-ui.page-head>

<x-ui.table :paginator="$assignments" search trash :title="__('a3.assignments')">
    <x-slot:filters>
        <x-form.select name="salary_template_id" :options="$templates->all()" :value="$templateId" :placeholder="__('a3.all_templates')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('a3.designation') }}</th>
        <th>{{ __('ui.template') }}</th>
        <th class="col-num">{{ __('ui.basic_salary') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($assignments as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-title">{{ $a->staff?->displayName() ?? '—' }}</div>
                @if($a->staff?->staff_no)<div class="ui-cell-sub">{{ $a->staff->staff_no }}</div>@endif
            </td>
            <td>{{ $a->staff?->designation?->title ?: '—' }}</td>
            <td>{{ $a->template?->name ?: '—' }}</td>
            <td class="col-num">{{ $a->template ? number_format($a->template->basic_salary, 2) : '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('payroll.staff.show', $a)" view-can="payroll.view"
                    :edit="route('payroll.staff.edit', $a)" edit-can="payroll.edit"
                    :delete="route('payroll.staff.destroy', $a)" delete-can="payroll.delete"
                    :restore="route('payroll.staff.restore', $a->id)"
                    :force="route('payroll.staff.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->staff?->displayName()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- QA M-8: the basic salary typed on the staff form is not what payroll pays — the template is. --}}
@if($unassigned->total() > 0)
    <x-ui.table :paginator="$unassigned" :per-page="false" :title="__('a3.staff_without_template')">
        <x-slot:head>
            <th>{{ __('ui.staff') }}</th>
            <th>{{ __('a3.designation') }}</th>
            <th class="col-num">{{ __('a3.recorded_basic') }}</th>
            <th class="col-actions">{{ __('ui.actions') }}</th>
        </x-slot:head>
        @foreach($unassigned as $s)
            <x-ui.tr :loop="$loop" :row="$s">
                <td>
                    <div class="ui-cell-title">{{ $s->displayName() }}</div>
                    @if($s->staff_no)<div class="ui-cell-sub">{{ $s->staff_no }}</div>@endif
                </td>
                <td>{{ $s->designation?->title ?: '—' }}</td>
                <td class="col-num">{{ $s->basic_salary > 0 ? number_format($s->basic_salary, 2) : '—' }}</td>
                <td class="ui-actions-cell">
                    @can('payroll.create')
                        <div class="ui-actions"><a href="{{ route('payroll.staff.create', ['staff_id' => $s->id]) }}" class="ui-act is-extra" title="{{ __('a3.assign_template') }}"><i class="fa-solid fa-link" aria-hidden="true"></i><span>{{ __('a3.assign_template') }}</span></a></div>
                    @endcan
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
    <p class="ui-head-sub">{{ __('a3.recorded_basic_note') }}</p>
@endif
@endsection
