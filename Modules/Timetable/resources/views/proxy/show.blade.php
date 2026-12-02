@extends('layouts.admin')
@section('title', __('p6.proxy_class'))

@section('content')
@php
    $tone = ['assigned' => 'info', 'taken' => 'success', 'cancelled' => 'danger'][$proxy->status] ?? 'muted';
@endphp

<x-ui.page-head :title="$proxy->slotLabel()" :subtitle="$proxy->date?->format('d M Y').' · '.__('p6.day_'.strtolower($proxy->date->englishDayOfWeek))" :back="route('timetable.proxy.index')">
    @if($canTake && $proxy->status === 'assigned' && ! $proxy->date->isFuture())
        <form method="POST" action="{{ route('timetable.proxy.taken', $proxy) }}" data-confirm="{{ __('p6.confirm_taken') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p6.mark_taken') }}" style="display:inline">
            @csrf
            <button type="submit" class="btn"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>{{ __('p6.mark_taken') }}</button>
        </form>
    @endif
    @can('timetable.edit')
        @unless($proxy->isCancelled())
            <a href="{{ route('timetable.proxy.edit', $proxy) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
            <form method="POST" action="{{ route('timetable.proxy.cancel', $proxy) }}" data-confirm="{{ __('p6.confirm_cancel') }}" data-confirm-ok="{{ __('p6.cancel_proxy') }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-ban" aria-hidden="true"></i>{{ __('p6.cancel_proxy') }}</button>
            </form>
        @endunless
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $proxy->date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.class') }}</dt><dd>{{ $proxy->schoolClass?->name }} {{ $proxy->section?->name }}</dd></div>
    <div><dt>{{ __('ui.period') }}</dt><dd>{{ $proxy->period?->name }} · {{ $proxy->period?->timeLabel() }}</dd></div>
    <div><dt>{{ __('ui.subject') }}</dt><dd>{{ $proxy->subject?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('p6.absent_teacher') }}</dt><dd>{{ $proxy->absentTeacher?->displayName() ?? '—' }}</dd></div>
    <div><dt>{{ __('p6.substitute') }}</dt><dd>{{ $proxy->substituteTeacher?->displayName() ?? '—' }}</dd></div>
    <div><dt>{{ __('p6.reason') }}</dt><dd>{{ __('p6.reason_'.$proxy->reason) }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :tone="$tone" :label="__('p6.status_'.$proxy->status)" /></dd></div>
    <div><dt>{{ __('p6.taken_at') }}</dt><dd>{{ $proxy->taken_at?->format('d M Y, H:i') ?? '—' }}</dd></div>
    <div><dt>{{ __('p6.recorded_by') }}</dt><dd>{{ $proxy->recorder?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $proxy->notes ?: '—' }}</dd></div>
</x-ui.detail>

<div class="card">
    <h2 style="margin:0 0 .8rem;font-size:1rem">{{ __('p6.history') }}</h2>
    @if($logs->isEmpty())
        <x-ui.empty :text="__('p6.history_empty')" />
    @else
        <ul class="pb-history">
            @foreach($logs as $log)
                <li>
                    <strong>{{ $log->causer_name ?? '—' }}</strong>
                    <span>{{ $log->description }}</span>
                    <small>{{ $log->created_at?->format('d M Y, H:i') }}</small>
                </li>
            @endforeach
        </ul>
    @endif
</div>

<style>
    .pb-history{ list-style:none; margin:0; padding:0; display:grid; gap:.5rem; }
    .pb-history li{ display:flex; flex-wrap:wrap; gap:.3rem .8rem; align-items:baseline; padding:.5rem .7rem; background:var(--surface-2); border:1px solid var(--border); border-radius:10px; font-size:.88rem; }
    .pb-history small{ color:var(--muted); margin-inline-start:auto; }
</style>
@endsection
