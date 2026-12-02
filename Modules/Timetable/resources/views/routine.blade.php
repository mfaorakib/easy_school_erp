@extends('layouts.admin')
@section('title', __('ui.class_routine'))

@section('content')
<x-ui.page-head :title="__('ui.class_routine')" />

<x-form method="GET" :action="route('timetable.routine')" :submit="__('ui.generate')" data-auto-submit>
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes->pluck('name', 'id')" :value="$classId" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections->pluck('name', 'id')" :value="$sectionId" col="4" />
    <x-form.input type="date" name="date" :label="__('p6.week_of')" :hint="__('p6.week_of_class_hint')" :value="$date?->toDateString()" col="4" />
</x-form>

@if(is_null($grid))
    <div class="card"><x-ui.empty :text="__('ui.select_class_section')" /></div>
@else
@php
    // Present only when a date was chosen: that week's effective routine (substitutes laid over the regular teachers).
    $dates = $grid['dates'] ?? null;
    $coveredMap = $grid['covered'] ?? [];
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
                            @endphp
                            <td>
                                @if(is_null($entry))
                                    <x-ui.badge tone="muted">—</x-ui.badge>
                                @else
                                    <strong>{{ optional($entry->subject)->name }}</strong><br>
                                    <small @if($covered) style="opacity:.6;text-decoration:line-through" @endif>
                                        {{ optional($entry->teacher)->displayName() }}@if(optional($entry->classroom)->room_no) · {{ optional($entry->classroom)->room_no }}@endif
                                    </small>
                                    @if($covered)
                                        <br><x-ui.badge tone="warning">{{ __('p6.covered_by', ['name' => $covered->substituteTeacher?->displayName() ?? '—']) }}</x-ui.badge>
                                    @endif
                                @endif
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
