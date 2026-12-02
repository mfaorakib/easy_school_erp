@extends('layouts.admin')
@section('title', __('p6.proxy_board'))

@section('content')
@php
    $dateStr = $date->toDateString();
    $isSchoolDay = in_array($board['day'], \Modules\Timetable\Models\TimetableEntry::DAYS, true);
    $periodsToCover = collect($board['groups'])->sum(fn ($g) => count($g['rows']));
    $covered = collect($board['groups'])->sum(fn ($g) => collect($g['rows'])->filter(fn ($r) => $r['proxy'])->count());
@endphp

<x-ui.page-head :title="__('p6.proxy_board')" :subtitle="__('p6.board_hint')">
    <a href="{{ route('timetable.proxy.index') }}" class="btn btn-ghost"><i class="fa-solid fa-list" aria-hidden="true"></i>{{ __('p6.proxy_log') }}</a>
    <a href="{{ route('timetable.proxy.report') }}" class="btn btn-ghost"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('p6.proxy_report') }}</a>
</x-ui.page-head>

{{-- 1. Which day --}}
<x-form method="GET" :action="route('timetable.proxy.board')" :submit="__('p6.show_board')" data-auto-submit>
    <x-form.input type="date" name="date" :label="__('ui.date')" :value="$dateStr" required col="4"
        :min="$yearBounds ? $yearBounds[0]->toDateString() : null" :max="$yearBounds ? $yearBounds[1]->toDateString() : null" />
    @foreach($board['extraIds'] as $id)<input type="hidden" name="extra[]" value="{{ $id }}">@endforeach
</x-form>

@unless($board['inYear'])
    <div class="card pb-warn" role="alert">
        <x-ui.badge tone="warning">{{ __('p6.outside_year_badge') }}</x-ui.badge>
        {{ $yearBounds
            ? __('p6.date_outside_year', ['from' => $yearBounds[0]->format('d M Y'), 'to' => $yearBounds[1]->format('d M Y')])
            : __('p6.err_no_year') }}
    </div>
@endunless

@if(! $isSchoolDay)
    <div class="card"><x-ui.empty :text="__('p6.no_school_day', ['day' => __('p6.day_'.$board['day'])])" /></div>
@else
    <p class="ui-head-sub pb-day">
        <strong>{{ __('p6.day_'.$board['day']) }}, {{ $date->format('d M Y') }}</strong>
        · {{ __('p6.board_counts', ['away' => count($board['groups']), 'periods' => $periodsToCover, 'covered' => $covered]) }}
    </p>

    {{-- 2. Add a teacher the system does not know is away --}}
    @if(count($board['extraOptions']))
    <x-form method="GET" :action="route('timetable.proxy.board')" :submit="__('p6.add_away')" data-auto-submit>
        <input type="hidden" name="date" value="{{ $dateStr }}">
        @foreach($board['extraIds'] as $id)<input type="hidden" name="extra[]" value="{{ $id }}">@endforeach
        <x-form.select name="add_teacher" :label="__('p6.add_absent_teacher')" :hint="__('p6.add_absent_hint')" :options="$board['extraOptions']" col="6" />
    </x-form>
    @endif

    {{-- 3. The board --}}
    @if(count($board['groups']) === 0)
        <div class="card"><x-ui.empty :text="__('p6.nobody_away')" /></div>
    @else
    <x-form :action="route('timetable.proxy.board.save')" :grid="false" :card="false" :submit="__('p6.save_all')" :cancel="route('timetable.proxy.index', ['from' => $dateStr, 'to' => $dateStr])">
        <input type="hidden" name="date" value="{{ $dateStr }}">
        @foreach($board['extraIds'] as $id)<input type="hidden" name="extra[]" value="{{ $id }}">@endforeach

        @foreach($board['groups'] as $g)
            @php $staff = $g['staff']; @endphp
            <div class="card pb-group">
                <div class="pb-head">
                    <div class="ui-cell-main">
                        <span class="ui-avatar">{{ mb_strtoupper(mb_substr($staff->displayName(), 0, 1)) }}</span>
                        <div>
                            <div class="ui-cell-title">{{ $staff->displayName() }}</div>
                            <div class="ui-cell-sub">{{ $staff->designation?->name }}</div>
                        </div>
                    </div>
                    <div class="pb-head-end">
                        <x-ui.badge :tone="match($g['source']) { 'leave' => 'warning', 'absent' => 'danger', 'proxy' => 'info', default => 'muted' }">{{ __('p6.away_source_'.$g['source']) }}</x-ui.badge>
                        @if($g['source'] === 'manual' && ! collect($g['rows'])->contains(fn ($r) => $r['proxy']))
                            <a class="ui-act" title="{{ __('p6.remove_away') }}" aria-label="{{ __('p6.remove_away') }}"
                               href="{{ route('timetable.proxy.board', ['date' => $dateStr, 'extra' => array_values(array_diff($board['extraIds'], [$staff->id])) ?: null]) }}">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i><span>{{ __('p6.remove_away') }}</span>
                            </a>
                        @endif
                    </div>
                </div>

                @if(count($g['rows']) === 0)
                    <x-ui.empty :text="__('p6.no_classes_that_day')" />
                @else
                <div class="ui-table-wrap">
                    <table class="es-table">
                        <thead>
                            <tr>
                                <th>{{ __('ui.class') }}</th>
                                <th>{{ __('ui.period') }}</th>
                                <th>{{ __('ui.subject') }}</th>
                                <th>{{ __('p6.substitute') }}</th>
                                <th>{{ __('p6.reason') }}</th>
                                <th>{{ __('ui.notes') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($g['rows'] as $row)
                            @php
                                $e = $row['entry']; $p = $row['proxy']; $rid = $e->id;
                            @endphp
                            <tr>
                                <td data-label="{{ __('ui.class') }}">
                                    <div class="ui-cell-title">{{ $e->schoolClass?->name }} {{ $e->section?->name }}</div>
                                    @if($e->classroom?->room_no)<div class="ui-cell-sub">{{ $e->classroom->room_no }}</div>@endif
                                </td>
                                <td data-label="{{ __('ui.period') }}">
                                    <div class="ui-cell-title">{{ $row['period']->name }}</div>
                                    <div class="ui-cell-sub">{{ $row['period']->timeLabel() }}</div>
                                </td>
                                <td data-label="{{ __('ui.subject') }}">{{ $e->subject?->name ?? '—' }}</td>

                                @if($p && $p->isTaken())
                                    {{-- A class that was already taken is a record, not a plan: it is changed from the log. --}}
                                    <td data-label="{{ __('p6.substitute') }}">
                                        <div class="ui-cell-title">{{ $p->substituteTeacher?->displayName() }}</div>
                                        <x-ui.badge tone="success" :label="__('p6.status_taken')" />
                                    </td>
                                    <td data-label="{{ __('p6.reason') }}">{{ __('p6.reason_'.$p->reason) }}</td>
                                    <td data-label="{{ __('ui.notes') }}">{{ $p->notes ?: '—' }}</td>
                                @elseif(count($row['options']) === 0)
                                    <td data-label="{{ __('p6.substitute') }}" colspan="3"><x-ui.badge tone="danger">{{ __('p6.no_free_teacher') }}</x-ui.badge></td>
                                @else
                                    <td data-label="{{ __('p6.substitute') }}">
                                        <x-form.select :name="'rows['.$rid.'][substitute_id]'" :options="$row['options']" :value="$p?->substitute_teacher_id"
                                            :placeholder="__('p6.pick_substitute')" :aria-label="__('p6.substitute')" />
                                        @if($p)
                                            <x-ui.badge tone="info" :label="__('p6.status_assigned')" />
                                            @can('timetable.edit')
                                                <x-form.checkbox :name="'rows['.$rid.'][cancel]'" :label="__('p6.cancel_this_proxy')" />
                                            @endcan
                                        @endif
                                    </td>
                                    <td data-label="{{ __('p6.reason') }}">
                                        <x-form.select :name="'rows['.$rid.'][reason]'" :options="$reasons" :value="$p?->reason ?? $g['reason']" :blank="false" :aria-label="__('p6.reason')" />
                                    </td>
                                    <td data-label="{{ __('ui.notes') }}">
                                        <x-form.input :name="'rows['.$rid.'][notes]'" :value="$p?->notes" maxlength="500" :aria-label="__('ui.notes')" />
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        @endforeach

        @if(count($board['idle']))
            <p class="ui-head-sub">{{ __('p6.away_no_classes', ['names' => implode(', ', $board['idle'])]) }}</p>
        @endif

        <div class="card">
            <x-form.checkbox name="mark_taken" :label="__('p6.mark_taken_now')" :hint="__('p6.mark_taken_hint')"
                :checked="$date->lt(now()->startOfDay())" :disabled="$date->isFuture()" />
        </div>
    </x-form>
    @endif
@endif

<style>
    .pb-day{ margin:.2rem 0 .8rem; }
    .pb-warn{ display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; margin-bottom:1rem; }
    .pb-group{ margin-bottom:1rem; }
    .pb-head{ display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.6rem; margin-bottom:.8rem; }
    .pb-head-end{ display:flex; align-items:center; gap:.5rem; }
    .pb-group td .es-field{ margin:0; }
    .pb-group td .es-check{ margin-top:.35rem; font-size:.8rem; }
</style>
@endsection
