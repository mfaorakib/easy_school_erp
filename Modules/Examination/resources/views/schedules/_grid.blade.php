{{-- The subject-by-subject schedule grid: a data-entry matrix, so it keeps its own table. --}}
<div class="ui-table-wrap">
<table class="no-stack">
    <thead><tr>
        <th>{{ __('a5.include') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.start_time') }}</th>
        <th>{{ __('ui.end_time') }}</th>
        <th>{{ __('ui.duration') }}</th>
        <th>{{ __('ui.room') }}</th>
        <th>{{ __('a5.full_mark') }}</th>
        <th>{{ __('a5.pass_mark') }}</th>
        <th>{{ __('ui.practical') }}</th>
    </tr></thead>
    <tbody>
    @foreach($subjects as $subject)
        @php($sch = $existing->get($subject->id))
        <tr>
            <td>
                {{-- Not a hidden-0 checkbox: an absent key means "not scheduled". --}}
                <input type="checkbox" name="include[{{ $subject->id }}]" value="1" {{ $sch ? 'checked' : '' }} @disabled($readonly) aria-label="{{ __('a5.include') }}: {{ $subject->name }}">
            </td>
            <td>
                {{ $subject->name }}
                @if($subject->has_practical)
                    <span class="badge" title="{{ __('ui.has_practical') }}">{{ __('ui.practical') }}</span>
                @endif
            </td>
            <td><input type="date" name="exam_date[{{ $subject->id }}]" min="2000-01-01" max="2100-12-31" value="{{ optional(optional($sch)->exam_date)->format('Y-m-d') }}" @disabled($readonly)></td>
            <td><input type="time" name="start_time[{{ $subject->id }}]" value="{{ $sch?->start_time ? \Illuminate\Support\Str::substr($sch->start_time, 0, 5) : '' }}" @disabled($readonly)></td>
            <td><input type="time" name="end_time[{{ $subject->id }}]" value="{{ $sch?->end_time ? \Illuminate\Support\Str::substr($sch->end_time, 0, 5) : '' }}" @disabled($readonly)></td>
            {{-- Read-only: the duration is start/end subtracted, never stored,
                 so it cannot disagree with the times beside it. --}}
            <td class="js-duration" data-subject="{{ $subject->id }}">{{ \App\Support\ExamTime::duration($sch?->durationMinutes()) }}</td>
            <td><input name="room[{{ $subject->id }}]" maxlength="50" value="{{ $sch->room ?? '' }}" placeholder="—" @disabled($readonly)></td>
            <td><input type="number" step="0.01" min="0" max="1000" name="full_mark[{{ $subject->id }}]" value="{{ $sch->full_mark ?? 100 }}" @disabled($readonly)></td>
            <td><input type="number" step="0.01" min="0" max="1000" name="pass_mark[{{ $subject->id }}]" value="{{ $sch->pass_mark ?? 33 }}" @disabled($readonly)></td>
            <td>
                @if($subject->has_practical)
                    <div class="es-subgrid">
                        <input type="date" name="practical_date[{{ $subject->id }}]" min="2000-01-01" max="2100-12-31"
                               value="{{ optional(optional($sch)->practical_date)->format('Y-m-d') }}"
                               title="{{ __('ui.practical_date') }}" @disabled($readonly)>
                        <div class="es-subrow">
                            <input type="time" name="practical_start_time[{{ $subject->id }}]"
                                   value="{{ $sch?->practical_start_time ? \Illuminate\Support\Str::substr($sch->practical_start_time, 0, 5) : '' }}"
                                   title="{{ __('ui.start_time') }}" @disabled($readonly)>
                            <input type="time" name="practical_end_time[{{ $subject->id }}]"
                                   value="{{ $sch?->practical_end_time ? \Illuminate\Support\Str::substr($sch->practical_end_time, 0, 5) : '' }}"
                                   title="{{ __('ui.end_time') }}" @disabled($readonly)>
                        </div>
                        <div class="es-subrow">
                            <input type="number" step="0.01" min="0" max="1000" name="practical_full_mark[{{ $subject->id }}]"
                                   value="{{ $sch->practical_full_mark ?? '' }}"
                                   placeholder="{{ __('ui.practical_full_mark') }}" title="{{ __('ui.practical_full_mark') }}" @disabled($readonly)>
                            <input type="number" step="0.01" min="0" max="1000" name="practical_pass_mark[{{ $subject->id }}]"
                                   value="{{ $sch->practical_pass_mark ?? '' }}"
                                   placeholder="{{ __('ui.practical_pass_mark') }}" title="{{ __('ui.practical_pass_mark') }}" @disabled($readonly)>
                        </div>
                    </div>
                @else
                    <span style="color:var(--muted)">—</span>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
<style>
    /* Nested practical inputs: a column of fluid rows, so no fixed pixel widths. */
    .es-subgrid{ display:grid; gap:.35rem; min-width:12rem; }
    .es-subrow{ display:flex; gap:.35rem; }
    .es-subrow > input{ flex:1 1 0; min-width:0; }
    table.no-stack td input[type="checkbox"]{ width:auto; }
</style>
