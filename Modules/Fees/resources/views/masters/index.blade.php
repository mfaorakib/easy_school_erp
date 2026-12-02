@extends('layouts.admin')
@section('title', __('ui.fee_masters'))

@section('content')
<x-ui.page-head :title="__('ui.fee_masters')">
    @can('fees.masters.view')
        <a href="{{ route('fees.receiptTemplate.edit') }}" class="btn btn-ghost"><i class="fa-solid fa-palette" aria-hidden="true"></i>{{ __('ui.receipt_design') }}</a>
    @endcan
    @can('fees.masters.edit')
        <a href="{{ route('fees.rules.edit') }}" class="btn btn-ghost"><i class="fa-solid fa-sliders" aria-hidden="true"></i>{{ __('p12.rules_title') }}</a>
    @endcan
    <x-ui.btn-add :href="route('fees.masters.create')" can="fees.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$masters" search trash selectable
            :bulk="route('fees.masters.bulk')" bulk-can="fees.masters.delete">
    <x-slot:filters>
        <x-form.select name="fee_group_id" :options="$groups" :value="request('fee_group_id')" :placeholder="__('a4.group').': '.__('ui.all')" />
        <x-form.select name="fee_type_id" :options="$types" :value="request('fee_type_id')" :placeholder="__('a4.type').': '.__('ui.all')" />
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('ui.classes').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a4.fee') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a4.due_date') }}</th>
        @if($autoLateFine)<th>{{ __('a4.fine') }}</th>@endif
        <th class="col-num">{{ __('a4.assigned') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($masters as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td><div class="ui-cell-title">{{ $m->type?->name ?? '—' }}</div><div class="ui-cell-sub">{{ $m->group?->name ?? '—' }}</div></td>
            <td>{{ $m->schoolClass?->name ?? __('a4.any_class') }}</td>
            <td class="col-num">{{ number_format($m->amount, 2) }}</td>
            <td>{{ $m->due_date?->format('d M Y') ?? '—' }}</td>
            @if($autoLateFine)<td>{{ $m->fine_type === 'none' ? '—' : ($m->fine_type === 'percentage' ? rtrim(rtrim(number_format((float) $m->fine_value, 2), '0'), '.').'%' : number_format((float) $m->fine_value, 2)) }}</td>@endif
            <td class="col-num">{{ $m->assignments_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.masters.show', $m)" view-can="fees.masters.view"
                    :edit="route('fees.masters.edit', $m)" edit-can="fees.masters.edit"
                    :delete="route('fees.masters.destroy', $m)" delete-can="fees.masters.delete"
                    :restore="route('fees.masters.restore', $m->id)"
                    :force="route('fees.masters.force', $m->id)"
                    :trashed="$m->trashed()" :name="($m->type?->name ?? '').' · '.($m->group?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
