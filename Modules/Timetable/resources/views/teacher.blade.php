@extends('layouts.admin')
@section('title', __('ui.teacher_timetable'))

@section('content')
<x-ui.page-head :title="__('ui.teacher_timetable')">
    @can('timetable.create')
        <a href="{{ route('timetable.proxy.board') }}" class="btn btn-ghost"><i class="fa-solid fa-repeat" aria-hidden="true"></i>{{ __('p6.proxy_board') }}</a>
    @endcan
</x-ui.page-head>

<x-form method="GET" :action="route('timetable.teacher')" :submit="__('ui.view')" data-auto-submit>
    <x-form.select name="teacher_id" :label="__('ui.teacher')" :options="$teachers->mapWithKeys(fn ($t) => [$t->id => $t->displayName()])" :value="$teacherId" col="6" />
    <x-form.input type="date" name="date" :label="__('p6.week_of')" :hint="__('p6.week_of_hint')" :value="$date?->toDateString()" col="4" />
</x-form>

@if(is_null($grid))
    <div class="card"><x-ui.empty :text="__('a5.select_teacher')" /></div>
@else
@php
    // Present only when a date was chosen: the week's effective routine (proxy classes laid over the regular one).
    $dates = $grid['dates'] ?? null;
    $coveredMap = $grid['covered'] ?? [];
    $extraMap = $grid['extra'] ?? [];
@endphp
<div class="card">
    @if($dates)
        <p class="ui-head-sub" style="margin:0 0 .8rem">
            {{ __('p6.effective_week', ['from' => reset($dates)->format('d M'), 'to' => end($dates)->format('d M Y')]) }}
        </p>
    @endif
    <div class="ui-table-wrap">
        <table class="no-stack">
            <thead>
                <tr>
                    <th>{{ __('ui.periods') }}</th>
                    @foreach($grid['days'] as $day)
                        <th>{{ ucfirst($day) }}@if($dates)<br><small>{{ $dates[$day]->format('d M') }}</small>@endif</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
            @foreach($grid['periods'] as $period)
                <tr>
                    <td>
                        <strong>{{ $period->name }}</strong><br>
                        <small>{{ $period->timeLabel() }}</small>
                    </td>
                    @if($period->is_break)
                        <td colspan="{{ count($grid['days']) }}">{{ __('ui.break') }}</td>
                    @else
                        @foreach($grid['days'] as $day)
                            @php
                                $key = $period->id.'|'.$day;
                                $entry = $grid['entries']->get($key);
                                $covered = $coveredMap[$key] ?? null;
                                $extras = $extraMap[$key] ?? [];
                            @endphp
                            <td>
                                @if(is_null($entry) && ! $covered && empty($extras))
                                    <x-ui.badge tone="muted">—</x-ui.badge>
                                @endif

                                @if($entry || $covered)
                                    {{-- Someone else took this class that day: the regular slot is shown struck through. --}}
                                    <div @if($covered) style="opacity:.6;text-decoration:line-through" @endif>
                                        <strong>{{ optional($entry?->subject ?? $covered?->subject)->name }}</strong><br>
                                        <small>
                                            {{ optional($entry?->schoolClass ?? $covered?->schoolClass)->name }}/{{ optional($entry?->section ?? $covered?->section)->name }}@if(optional($entry?->classroom)->room_no) · {{ optional($entry->classroom)->room_no }}@endif
                                        </small>
                                    </div>
                                    @if($covered)
                                        <x-ui.badge tone="warning">{{ __('p6.covered_by', ['name' => $covered->substituteTeacher?->displayName() ?? '—']) }}</x-ui.badge>
                                    @endif
                                @endif

                                {{-- Periods this teacher took for someone else that day. --}}
                                @foreach($extras as $p)
                                    <div style="margin-top:.3rem">
                                        <x-ui.badge tone="info">{{ __('p6.proxy_for', ['name' => $p->absentTeacher?->displayName() ?? '—']) }}</x-ui.badge><br>
                                        <strong>{{ $p->subject?->name }}</strong><br>
                                        <small>{{ $p->schoolClass?->name }}/{{ $p->section?->name }}</small>
                                    </div>
                                @endforeach
                            </td>
                        @endforeach
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
