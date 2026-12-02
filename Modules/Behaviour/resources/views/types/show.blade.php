@extends('layouts.admin')
@section('title', __('ui.behaviour_types'))

@section('content')
<x-ui.page-head :title="$type->title" :subtitle="__('ui.behaviour_types')" :back="route('behaviour.types.index')">
    @can('behaviour.edit')
        <a href="{{ route('behaviour.types.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a8.title') => $type->title,
    __('ui.points') => ($type->point > 0 ? '+' : '').rtrim(rtrim(number_format($type->point, 2, '.', ''), '0'), '.'),
    __('ui.status') => $type->is_active ? __('ui.active') : __('ui.inactive'),
    __('a8.records_col') => $records->total(),
]" />

<x-ui.table :paginator="$records" :title="__('a8.records_col')" :empty="__('a8.no_records_of_type')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th class="col-num">{{ __('ui.points') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($records as $r)
        @php($rec = $r->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->incident_date?->format('d M Y') }}</td>
            <td><div class="ui-cell-title">{{ $r->student?->full_name }}</div><div class="ui-cell-sub">{{ $r->student?->admission_no }}</div></td>
            <td>{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</td>
            <td class="col-num"><x-ui.badge :tone="$r->points >= 0 ? 'success' : 'danger'" :label="(string) $r->points" /></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="route('behaviour.records.show', $r)" view-can="behaviour.view" :name="$r->student?->full_name" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
