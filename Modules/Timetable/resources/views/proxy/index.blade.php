@extends('layouts.admin')
@section('title', __('p6.proxy_log'))

@section('content')
@php
    $canEdit = auth()->user()?->can('timetable.edit');
    // Exports carry the same filters (and the Trash tab) the list is showing.
    $exportQuery = request()->only(\Modules\Timetable\Support\ProxyListFilter::KEYS) + (request()->boolean('trashed') ? ['trashed' => 1] : []);
@endphp

<x-ui.page-head :title="__('p6.proxy_log')" :subtitle="__('p6.log_hint')">
    <x-ui.btn-add :href="route('timetable.proxy.board')" :label="__('p6.assign_proxies')" can="timetable.create" />
    <a href="{{ route('timetable.proxy.report') }}" class="btn btn-ghost"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('p6.proxy_report') }}</a>
</x-ui.page-head>

<x-ui.table :paginator="$proxies" :search="__('p6.log_search_ph')" trash selectable
            :bulk="route('timetable.proxy.bulk')" bulk-can="timetable.delete">
    <x-slot:filters>
        <x-form.input type="date" name="from" :value="request('from')" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="request('to')" :aria-label="__('ui.to')" />
        <x-form.select name="absent_id" :options="$teachers" :value="request('absent_id')" :placeholder="__('p6.absent_teacher').': '.__('ui.all')" />
        <x-form.select name="substitute_id" :options="$teachers" :value="request('substitute_id')" :placeholder="__('p6.substitute').': '.__('ui.all')" />
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('ui.class').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('ui.section').': '.__('ui.all')" />
        <x-form.select name="status" :options="$statuses" :value="request('status')" :placeholder="__('ui.status').': '.__('ui.all')" />
        <x-form.select name="reason" :options="$reasons" :value="request('reason')" :placeholder="__('p6.reason').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:toolbar>
        <a class="btn btn-sm btn-ghost" href="{{ route('timetable.proxy.export', ['format' => 'csv'] + $exportQuery) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i>{{ __('p6.export_csv') }}</a>
        <a class="btn btn-sm btn-ghost" href="{{ route('timetable.proxy.export', ['format' => 'pdf'] + $exportQuery) }}" target="_blank" data-turbo="false"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p6.export_pdf') }}</a>
    </x-slot:toolbar>

    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('p6.absent_teacher') }}</th>
        <th>{{ __('p6.substitute') }}</th>
        <th>{{ __('p6.reason') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($proxies as $p)
        @php
            $mine = $staffId !== null && $staffId === (int) $p->substitute_teacher_id;
            $canTake = ! $p->trashed() && $p->status === 'assigned' && ! $p->date->isFuture() && ($canEdit || $mine);
        @endphp
        <x-ui.tr :loop="$loop" :row="$p">
            <td>
                <div class="ui-cell-title">{{ $p->date?->format('d M Y') }}</div>
                <div class="ui-cell-sub">{{ __('p6.day_'.strtolower($p->date?->englishDayOfWeek ?? 'friday')) }}</div>
            </td>
            <td>
                <div class="ui-cell-title">{{ $p->schoolClass?->name }} {{ $p->section?->name }}</div>
                <div class="ui-cell-sub">{{ $p->period?->name }} · {{ $p->period?->timeLabel() }} · {{ $p->subject?->name }}</div>
            </td>
            <td>{{ $p->absentTeacher?->displayName() ?? '—' }}</td>
            <td><div class="ui-cell-title">{{ $p->substituteTeacher?->displayName() ?? '—' }}</div>@if($mine)<div class="ui-cell-sub">{{ __('p6.that_is_you') }}</div>@endif</td>
            <td>{{ __('p6.reason_'.$p->reason) }}@if($p->notes)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($p->notes, 60) }}</div>@endif</td>
            <td>
                <x-ui.badge :tone="['assigned' => 'info', 'taken' => 'success', 'cancelled' => 'danger'][$p->status] ?? 'muted'" :label="__('p6.status_'.$p->status)" />
                @if($p->taken_at)<div class="ui-cell-sub">{{ $p->taken_at->format('d M, H:i') }}</div>@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('timetable.proxy.show', $p)" view-can="timetable.view"
                    :edit="$p->isCancelled() ? null : route('timetable.proxy.edit', $p)" edit-can="timetable.edit"
                    :delete="route('timetable.proxy.destroy', $p)" delete-can="timetable.delete"
                    :restore="route('timetable.proxy.restore', $p->id)"
                    :force="route('timetable.proxy.force', $p->id)"
                    :trashed="$p->trashed()" :name="$p->date?->format('d M Y').' '.$p->slotLabel()">
                    @if($canTake)
                        <form method="POST" action="{{ route('timetable.proxy.taken', $p) }}" data-confirm="{{ __('p6.confirm_taken') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p6.mark_taken') }}">
                            @csrf
                            <button type="submit" class="ui-act is-extra" title="{{ __('p6.mark_taken') }}" aria-label="{{ __('p6.mark_taken') }}"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ __('p6.mark_taken') }}</span></button>
                        </form>
                    @endif
                    @if(! $p->trashed() && ! $p->isCancelled() && $canEdit)
                        <form method="POST" action="{{ route('timetable.proxy.cancel', $p) }}" data-confirm="{{ __('p6.confirm_cancel') }}" data-confirm-ok="{{ __('p6.cancel_proxy') }}">
                            @csrf
                            <button type="submit" class="ui-act is-extra" title="{{ __('p6.cancel_proxy') }}" aria-label="{{ __('p6.cancel_proxy') }}"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>{{ __('p6.cancel_proxy') }}</span></button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
