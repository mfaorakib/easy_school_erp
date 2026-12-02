{{--
    The weekly grid shared by the class and teacher routines: periods down, days across.
    Needs: $periods, $days (lowercase weekday names), $cells ("periodId|day" => TimetableEntry),
           $mode ('class' shows teacher + room, 'teacher' shows class/section + room).
--}}
<table class="grid rt">
    <thead>
        <tr>
            <th class="w-period">{{ __('p2.period') }}</th>
            @foreach($days as $day)
                <th class="c">{{ __('p2.dow.'.$day) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($periods as $period)
            @if($period->is_break)
                <tr>
                    <td class="per t-start"><b>{{ $period->name }}</b><br><span class="tm">{{ $period->timeLabel() }}</span></td>
                    <td colspan="{{ max(1, count($days)) }}" class="brk">{{ __('p2.break') }}</td>
                </tr>
            @else
                <tr>
                    <td class="per t-start"><b>{{ $period->name }}</b><br><span class="tm">{{ $period->timeLabel() }}</span></td>
                    @foreach($days as $day)
                        @php $e = $cells[$period->id.'|'.$day] ?? null; @endphp
                        <td class="c cell">
                            @if($e)
                                <b>{{ $e->subject?->name ?? '—' }}</b>
                                @if($mode === 'class' && $e->teacher)<br><span class="sm">{{ $e->teacher->displayName() }}</span>@endif
                                @if($mode === 'teacher')<br><span class="sm">{{ $e->schoolClass?->name }}{{ $e->section ? ' - '.$e->section->name : '' }}</span>@endif
                                @if($e->classroom)<br><span class="sm">{{ __('p2.room') }} {{ $e->classroom->room_no }}</span>@endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endif
        @empty
            <tr><td colspan="{{ count($days) + 1 }}" class="empty">{{ __('p2.no_periods') }}</td></tr>
        @endforelse
    </tbody>
</table>
