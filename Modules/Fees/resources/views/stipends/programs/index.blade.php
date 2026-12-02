@extends('layouts.admin')
@section('title', __('ui.stipend_programs'))

@section('content')
<x-ui.page-head :title="__('ui.stipend_programs')">
    <a href="{{ route('fees.stipends.awards.index') }}" class="btn btn-ghost"><i class="fa-solid fa-award" aria-hidden="true"></i>{{ __('ui.stipend_awards') }}</a>
    <a href="{{ route('fees.stipends.report') }}" class="btn btn-ghost"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('ui.stipend_report') }}</a>
    <x-ui.btn-add :href="route('fees.stipends.programs.create')" can="stipends.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$programs" search trash selectable
            :bulk="route('fees.stipends.programs.bulk')" bulk-can="stipends.manage">
    <x-slot:filters>
        <x-form.select name="source" :value="request('source')" :placeholder="__('ui.stipend_source').': '.__('ui.all')"
                       :options="collect(\Modules\Fees\Models\StipendProgram::SOURCES)->mapWithKeys(fn ($s) => [$s => __('ui.stipend_source_'.$s)])->all()" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.stipend_source') }}</th>
        <th>{{ __('ui.stipend_funder') }}</th>
        <th class="col-num">{{ __('ui.stipend_default_amount') }}</th>
        <th class="col-num">{{ __('ui.stipend_awards') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($programs as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td><div class="ui-cell-title">{{ $p->name }}</div>@if($p->code)<div class="ui-cell-sub">{{ $p->code }}</div>@endif</td>
            <td><x-ui.badge tone="info" :label="__('ui.stipend_source_'.$p->source)" /></td>
            <td>{{ $p->funder ?: '—' }}</td>
            <td class="col-num">{{ number_format((float) $p->default_amount, 2) }}</td>
            <td class="col-num">{{ $p->awards_count }}</td>
            <td><x-ui.badge :status="$p->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.stipends.programs.show', $p)" view-can="stipends.view"
                    :edit="route('fees.stipends.programs.edit', $p)" edit-can="stipends.manage"
                    :delete="route('fees.stipends.programs.destroy', $p)" delete-can="stipends.manage"
                    :restore="route('fees.stipends.programs.restore', $p->id)"
                    :force="route('fees.stipends.programs.force', $p->id)"
                    :trashed="$p->trashed()" :name="$p->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
