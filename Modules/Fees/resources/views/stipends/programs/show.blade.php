@extends('layouts.admin')
@section('title', __('ui.stipend_programs'))

@section('content')
<x-ui.page-head :title="$program->name" :subtitle="__('ui.stipend_programs')" :back="route('fees.stipends.programs.index')">
    @can('stipends.manage')
        <a href="{{ route('fees.stipends.programs.edit', $program) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $program->name,
    __('a4.code') => $program->code,
    __('ui.stipend_source') => __('ui.stipend_source_'.$program->source),
    __('ui.stipend_funder') => $program->funder,
    __('ui.stipend_default_amount') => number_format((float) $program->default_amount, 2),
    __('ui.description') => $program->description,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$program->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :paginator="$awards" :title="__('ui.stipend_awards')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($awards as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $a->student?->admission_no }}</div></td>
            <td><x-ui.badge :status="$a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('fees.stipends.awards.show', $a)" view-can="stipends.view"
                                  :edit="route('fees.stipends.awards.edit', $a)" edit-can="stipends.manage" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
