@extends('layouts.admin')
@section('title', __('ui.exam_schedule'))

@section('content')
<div class="page-head"><h1>{{ __('ui.exam_schedule') }}</h1></div>

<div class="card">
    <form method="GET" action="{{ route('exam.schedules.index') }}">
        <div class="grid">
            <div><label>{{ __('ui.exams') }}</label>
                <select name="exam_id"><option value="">—</option>
                    @foreach($exams as $e)<option value="{{ $e->id }}" {{ $examId == $e->id ? 'selected' : '' }}>{{ $e->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.classes') }}</label>
                <select name="class_id"><option value="">—</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}" {{ $classId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.sections') }}</label>
                <select name="section_id"><option value="">—</option>
                    @foreach($sections as $s)<option value="{{ $s->id }}" {{ $sectionId == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                </select></div>
            <div style="display:flex;align-items:flex-end"><button class="btn">{{ __('ui.load') }}</button></div>
        </div>
    </form>
</div>

@if($subjects->isNotEmpty())
<div class="card">
    <form method="POST" action="{{ route('exam.schedules.store') }}">
        @csrf
        <input type="hidden" name="exam_id" value="{{ $examId }}">
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="section_id" value="{{ $sectionId }}">
        <div class="overflow-x-auto">
        <table>
            <thead><tr>
                <th>Include</th>
                <th>{{ __('ui.subjects') }}</th>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('ui.start_time') }}</th>
                <th>{{ __('ui.end_time') }}</th>
                <th>{{ __('ui.duration') }}</th>
                <th>{{ __('ui.room') }}</th>
                <th>Full mark</th>
                <th>Pass mark</th>
                <th>{{ __('ui.practical') }}</th>
            </tr></thead>
            <tbody>
            @foreach($subjects as $subject)
                @php($sch = $existing->get($subject->id))
                <tr>
                    <td><input type="checkbox" name="include[{{ $subject->id }}]" value="1" {{ $sch ? 'checked' : '' }} style="width:auto"></td>
                    <td>
                        {{ $subject->name }}
                        @if($subject->has_practical)
                            <span class="badge" title="{{ __('ui.has_practical') }}">{{ __('ui.practical') }}</span>
                        @endif
                    </td>
                    <td><input type="date" name="exam_date[{{ $subject->id }}]" value="{{ optional(optional($sch)->exam_date)->format('Y-m-d') }}"></td>
                    <td><input type="time" name="start_time[{{ $subject->id }}]" value="{{ $sch?->start_time ? \Illuminate\Support\Str::substr($sch->start_time, 0, 5) : '' }}"></td>
                    <td><input type="time" name="end_time[{{ $subject->id }}]" value="{{ $sch?->end_time ? \Illuminate\Support\Str::substr($sch->end_time, 0, 5) : '' }}"></td>
                    {{-- Read-only: the duration is start/end subtracted, never stored,
                         so it cannot disagree with the times beside it. --}}
                    <td class="js-duration" data-subject="{{ $subject->id }}">{{ \App\Support\ExamTime::duration($sch?->durationMinutes()) }}</td>
                    <td><input name="room[{{ $subject->id }}]" value="{{ $sch->room ?? '' }}" placeholder="—"></td>
                    <td><input type="number" step="any" name="full_mark[{{ $subject->id }}]" value="{{ $sch->full_mark ?? 100 }}"></td>
                    <td><input type="number" step="any" name="pass_mark[{{ $subject->id }}]" value="{{ $sch->pass_mark ?? 33 }}"></td>
                    <td>
                        @if($subject->has_practical)
                            <div style="display:grid;gap:.35rem;min-width:190px">
                                <input type="date" name="practical_date[{{ $subject->id }}]"
                                       value="{{ optional(optional($sch)->practical_date)->format('Y-m-d') }}"
                                       title="{{ __('ui.practical_date') }}">
                                <div style="display:flex;gap:.35rem">
                                    <input type="time" name="practical_start_time[{{ $subject->id }}]"
                                           value="{{ $sch?->practical_start_time ? \Illuminate\Support\Str::substr($sch->practical_start_time, 0, 5) : '' }}"
                                           title="{{ __('ui.start_time') }}" style="flex:1">
                                    <input type="time" name="practical_end_time[{{ $subject->id }}]"
                                           value="{{ $sch?->practical_end_time ? \Illuminate\Support\Str::substr($sch->practical_end_time, 0, 5) : '' }}"
                                           title="{{ __('ui.end_time') }}" style="flex:1">
                                </div>
                                <div style="display:flex;gap:.35rem">
                                    <input type="number" step="any" name="practical_full_mark[{{ $subject->id }}]"
                                           value="{{ $sch->practical_full_mark ?? '' }}"
                                           placeholder="{{ __('ui.practical_full_mark') }}" title="{{ __('ui.practical_full_mark') }}" style="flex:1">
                                    <input type="number" step="any" name="practical_pass_mark[{{ $subject->id }}]"
                                           value="{{ $sch->practical_pass_mark ?? '' }}"
                                           placeholder="{{ __('ui.practical_pass_mark') }}" title="{{ __('ui.practical_pass_mark') }}" style="flex:1">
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
        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.save') }}</button></div>
    </form>
</div>

<script>
// Keep the Duration cell in step with the times as they are typed, using the
// same rule the server uses (null when either end is missing or end <= start),
// so what the page shows before saving matches what it shows after.
(function () {
    var H = @json(__('ui.hours_short')), M = @json(__('ui.minutes_short')), EMPTY = '—';

    function fmt(mins) {
        if (mins === null || mins <= 0) return EMPTY;
        var h = Math.floor(mins / 60), m = mins % 60, out = [];
        if (h > 0) out.push(h + H);
        if (m > 0 || h === 0) out.push(m + M);
        return out.join(' ');
    }

    function minutes(start, end) {
        if (!start || !end) return null;
        var a = start.split(':'), b = end.split(':');
        var s = (+a[0]) * 60 + (+a[1]), e = (+b[0]) * 60 + (+b[1]);
        return e > s ? e - s : null;
    }

    function sync(id) {
        var cell = document.querySelector('.js-duration[data-subject="' + id + '"]');
        if (!cell) return;
        var s = document.querySelector('[name="start_time[' + id + ']"]');
        var e = document.querySelector('[name="end_time[' + id + ']"]');
        cell.textContent = fmt(minutes(s && s.value, e && e.value));
    }

    document.querySelectorAll('input[type="time"]').forEach(function (el) {
        var m = el.name.match(/^(start_time|end_time)\[(\d+)\]$/);
        if (!m) return;
        el.addEventListener('input', function () { sync(m[2]); });
    });
})();
</script>
@endif
@endsection
