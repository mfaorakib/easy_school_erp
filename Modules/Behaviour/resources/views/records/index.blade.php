@extends('layouts.admin')
@section('title', __('ui.behaviour_record'))

@section('content')
<x-ui.page-head :title="__('ui.behaviour_record')">
    <x-ui.btn-add :href="route('behaviour.records.create')" can="behaviour.create" />
</x-ui.page-head>

<x-ui.table :paginator="$records" search trash selectable
            :bulk="route('behaviour.records.bulk')" bulk-can="behaviour.delete"
            :empty="request()->boolean('trashed') ? null : __('a8.no_behaviour_yet')">
    <x-slot:filters>
        @if(request()->filled('student_id'))<input type="hidden" name="student_id" value="{{ (int) request('student_id') }}">@endif
        <x-form.select name="behaviour_type_id" :options="$types" :value="request('behaviour_type_id')" :placeholder="__('a8.all_types')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('a8.behaviour') }}</th>
        <th class="col-num">{{ __('ui.points') }}</th>
        <th>{{ __('ui.comment') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($records as $r)
        @php($rec = $r->student?->liveRecord?->first())
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->incident_date?->format('d M Y') }}</td>
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_substr((string) $r->student?->full_name, 0, 1) }}</span>
                    <div><div class="ui-cell-title">{{ $r->student?->full_name }}</div><div class="ui-cell-sub">{{ $r->student?->admission_no }}</div></div>
                </div>
            </td>
            <td>
                <div class="ui-cell-title">{{ trim(($rec?->schoolClass?->name ?? '').' '.($rec?->section?->name ?? '')) ?: '—' }}</div>
                @if($rec?->roll_no)<div class="ui-cell-sub">{{ __('ui.roll') }} {{ $rec->roll_no }}</div>@endif
            </td>
            <td>{{ $r->type?->title }}</td>
            <td class="col-num"><x-ui.badge :tone="$r->points >= 0 ? 'success' : 'danger'" :label="($r->points > 0 ? '+' : '').rtrim(rtrim(number_format($r->points, 2, '.', ''), '0'), '.')" /></td>
            <td>{{ $r->comment ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('behaviour.records.show', $r)" view-can="behaviour.view"
                    :edit="route('behaviour.records.edit', $r)" edit-can="behaviour.edit"
                    :delete="route('behaviour.records.destroy', $r)" delete-can="behaviour.delete"
                    :restore="route('behaviour.records.restore', $r->id)"
                    :force="route('behaviour.records.force', $r->id)"
                    :trashed="$r->trashed()" :name="($r->student?->full_name ?? '').' — '.($r->type?->title ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
