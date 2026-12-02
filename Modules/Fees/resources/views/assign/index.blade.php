@extends('layouts.admin')
@section('title', __('ui.fee_assign'))

@section('content')
<x-ui.page-head :title="__('ui.fee_assign')">
    @can('fees.view')
        <a href="{{ route('fees.assignments.index') }}" class="btn btn-ghost"><i class="fa-solid fa-list-check" aria-hidden="true"></i>{{ __('a4.all_assignments') }}</a>
    @endcan
</x-ui.page-head>

@can('fees.collect')
<div class="card">
    <h3 style="margin-top:0">{{ __('a4.assign_title') }}</h3>
    <p class="ui-cell-sub" style="margin:0 0 .75rem">{{ __('a4.assign_hint') }}</p>
    <x-form :card="false" :action="route('fees.assign.store')" :submit="__('ui.assign')">
        <x-form.select name="fee_master_id" :label="__('a4.fee')" :options="$masterOptions" required col="6" />
        <x-form.select name="section_id" :label="__('ui.sections').' ('.__('ui.optional').')'" :options="$sections" :placeholder="__('a4.all_sections')" col="6" />
    </x-form>
</div>
@endcan

<x-ui.table :paginator="$masters" search :title="__('a4.fees_and_assigned')">
    <x-slot:head>
        <th>{{ __('a4.fee') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a4.assigned') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($masters as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td><div class="ui-cell-title">{{ $m->type?->name ?? '—' }}</div><div class="ui-cell-sub">{{ $m->group?->name ?? '—' }}</div></td>
            <td>{{ $m->schoolClass?->name ?? __('a4.any_class') }}</td>
            <td class="col-num">{{ number_format($m->amount, 2) }}</td>
            <td class="col-num"><x-ui.badge tone="info" :label="$m->assignments_count" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.masters.show', $m)" view-can="fees.masters.view"
                    :edit="route('fees.masters.edit', $m)" edit-can="fees.masters.edit"
                    :delete="route('fees.masters.destroy', $m)" delete-can="fees.masters.delete"
                    :name="($m->type?->name ?? '').' · '.($m->group?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
