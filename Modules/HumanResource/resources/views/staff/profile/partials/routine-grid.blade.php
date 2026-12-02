{{--
    A teacher's weekly routine for one session. Needs $routine (ClassesTab::routine) and $year.
    With ?date= it is that week's EFFECTIVE routine: slots a substitute took are struck through with
    "Covered by X", and periods this teacher took for someone else are added as "Proxy for Y" — the same
    markers the Timetable module's teacher page uses.
--}}
@php
    $periods = $routine['periods'];
    $days = $routine['days'];
    $cells = $routine['cells'];
    $highlight = $routine['highlightDay'];
    $week = $routine['week'];
@endphp

<div class="card">
    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;margin-bottom:.75rem">
        <h3 class="tp-sec-title" style="margin:0">
            <i class="fa-solid fa-table-cells" aria-hidden="true"></i> {{ __('p11.weekly_routine') }}
            @if($year)<span class="ui-cell-sub">· {{ $year->title }}</span>@endif
        </h3>
        <div class="no-print" style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p11.print_routine') }}</button>
            @can('timetable.view')
                @if($ctx->isActiveYear())
                    <a class="btn btn-ghost btn-sm" href="{{ route('timetable.teacher', ['teacher_id' => $staff->id] + ($routine['focus'] ? ['date' => $routine['focus']->toDateString()] : [])) }}"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('p11.open_timetable') }}</a>
                @endif
            @endcan
        </div>
    </div>

    @if($routine['canProxy'])
        <form method="GET" action="{{ route('hr.staff.show', $staff) }}" class="ui-filter no-print" data-auto-submit style="margin-bottom:.75rem">
            <input type="hidden" name="tab" value="classes">
            <input type="hidden" name="year" value="{{ $ctx->yearId }}">
            <label for="tp-routine-date" style="font-weight:600">{{ __('p11.week_of') }}</label>
            <input id="tp-routine-date" type="date" name="date" value="{{ $routine['focus']?->toDateString() }}" min="{{ $routine['dateMin'] }}" max="{{ $routine['dateMax'] }}">
            @if($routine['effective'])
                <a class="btn btn-sm btn-ghost" href="{{ route('hr.staff.show', ['staff' => $staff, 'tab' => 'classes', 'year' => $ctx->yearId]) }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('p11.regular_week') }}</a>
            @endif
        </form>
    @endif

    @if($routine['effective'])
        <p class="ui-head-sub" style="margin:0 0 .8rem">{{ __('p11.effective_week', ['from' => reset($week)->format('d M'), 'to' => end($week)->format('d M Y')]) }}</p>
    @endif

    @if(! $routine['hasEntries'] && $cells === [])
        <x-ui.empty :text="__('p11.no_routine')" icon="fa-table-cells" />
    @else
        <div class="ui-table-wrap">
            <table class="no-stack tp-grid">
                <thead>
                    <tr>
                        <th>{{ __('p11.period') }}</th>
                        @foreach($days as $day)
                            <th class="{{ $highlight === $day ? 'is-today' : '' }}">
                                {{ __('p6.day_'.$day) }}
                                @if($week)<small class="sub">{{ $week[$day]->format('d M') }}</small>@endif
                                @if($highlight === $day && $routine['highlightIsToday'])<small class="sub">{{ __('p11.today') }}</small>@endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                @foreach($periods as $period)
                    @if($period->is_break)
                        <tr class="is-break"><td><strong>{{ $period->name }}</strong><span class="sub" dir="ltr">{{ $period->timeLabel() }}</span></td><td colspan="{{ count($days) }}">{{ __('p11.break') }}</td></tr>
                    @else
                        <tr>
                            <td><strong>{{ $period->name }}</strong><span class="sub" dir="ltr">{{ $period->timeLabel() }}</span></td>
                            @foreach($days as $day)
                                @php($items = $cells[$period->id.'|'.$day] ?? [])
                                <td class="{{ $highlight === $day ? 'is-today' : '' }}">
                                    @forelse($items as $item)
                                        <div class="cell {{ ! empty($item['covered_by']) ? 'is-covered' : '' }}">
                                            <strong>{{ $item['subject'] }}</strong>
                                            <span class="sub">{{ $item['class'] }} / {{ $item['section'] }}@if($item['room']) · {{ $item['room'] }}@endif</span>
                                        </div>
                                        @if(! empty($item['covered_by']))
                                            <x-ui.badge tone="warning">{{ __('p11.covered_by', ['name' => $item['covered_by']]) }}</x-ui.badge>
                                        @endif
                                        @if($item['kind'] === 'proxy')
                                            <x-ui.badge tone="info">{{ __('p11.proxy_for', ['name' => $item['proxy_for']]) }}</x-ui.badge>
                                        @endif
                                    @empty
                                        <span class="free">{{ __('p11.free') }}</span>
                                    @endforelse
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>{{ __('p11.workload') }}</td>
                        @foreach($days as $day)
                            <td class="{{ $highlight === $day ? 'is-today' : '' }}">{{ __('p11.n_periods', ['n' => $routine['perDay'][$day] ?? 0]) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="tp-note"><b>{{ __('p11.total_per_week', ['n' => $routine['total']]) }}</b>
            @if($routine['effective']) · {{ __('p11.effective_note') }}@endif</p>
    @endif
</div>
