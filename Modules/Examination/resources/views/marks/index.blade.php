@extends('layouts.admin')
@section('title', __('ui.marks_entry'))

@section('content')
<div class="page-head"><h1>{{ __('ui.marks_entry') }}</h1></div>

<div class="card">
    <form method="GET" action="{{ route('exam.marks.index') }}">
        <div class="grid">
            <div><label>{{ __('ui.exams') }}</label>
                <select name="exam_id" onchange="this.form.submit()"><option value="">—</option>
                    @foreach($exams as $e)<option value="{{ $e->id }}" {{ $examId == $e->id ? 'selected' : '' }}>{{ $e->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.classes') }}</label>
                <select name="class_id" onchange="this.form.submit()"><option value="">—</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}" {{ $classId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.sections') }}</label>
                <select name="section_id" onchange="this.form.submit()"><option value="">—</option>
                    @foreach($sections as $s)<option value="{{ $s->id }}" {{ $sectionId == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.subjects') }}</label>
                <select name="subject_id" onchange="this.form.submit()"><option value="">—</option>
                    @foreach($subjects as $sch)<option value="{{ $sch->subject_id }}" {{ $subjectId == $sch->subject_id ? 'selected' : '' }}>{{ optional($sch->subject)->name }}</option>@endforeach
                </select></div>
        </div>
    </form>
</div>

@if($subjectId && $schedule)
<div class="card">
    <p class="empty" style="text-align:left;color:var(--muted);padding:0 0 .5rem">
        {{ __('ui.theory_marks') }}: {{ (int) $schedule->full_mark }} · {{ __('ui.pass_mark') }}: {{ (int) $schedule->pass_mark }}
        @if($schedule->hasPractical())
            &nbsp;·&nbsp; {{ __('ui.practical') }}: {{ (int) $schedule->practical_full_mark }} · {{ __('ui.pass_mark') }}: {{ (int) $schedule->practical_pass_mark }}
            &nbsp;·&nbsp; <strong>{{ __('ui.total') }}: {{ (int) $schedule->combinedFullMark() }}</strong>
        @endif
        @if($schedule->exam_date)
            <br>{{ $schedule->exam_date->format('d M Y') }}
            @if($schedule->start_time) · {{ \App\Support\ExamTime::range($schedule->start_time, $schedule->end_time) }}@endif
            @if($schedule->durationMinutes()) · {{ \App\Support\ExamTime::duration($schedule->durationMinutes()) }}@endif
            @if($schedule->room) · {{ __('ui.room') }} {{ $schedule->room }}@endif
        @endif
    </p>
    @if(empty($roster))<div class="empty">No live students.</div>@else
    <form method="POST" action="{{ route('exam.marks.store') }}">
        @csrf
        <input type="hidden" name="exam_id" value="{{ $examId }}">
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="section_id" value="{{ $sectionId }}">
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
        <div class="overflow-x-auto">
        <table>
            <thead><tr>
                <th>Roll</th><th>{{ __('ui.name') }}</th>
                <th>@if($schedule->hasPractical()){{ __('ui.theory_marks') }}@else{{ __('ui.marks') }}@endif</th>
                @if($schedule->hasPractical())<th>{{ __('ui.practical_marks') }}</th><th>{{ __('ui.total') }}</th>@endif
                <th>{{ __('ui.absent') }}</th>
            </tr></thead>
            <tbody>
            @foreach($roster as $row)
                <tr>
                    <td>{{ $row['roll_no'] ?? '—' }}</td>
                    <td>{{ $row['student']->full_name }}</td>
                    <td><input type="number" step="any" class="js-theory" data-student="{{ $row['student']->id }}"
                               name="marks[{{ $row['student']->id }}]" value="{{ $row['marks'] }}" style="width:100px"
                               min="0" max="{{ $schedule->full_mark }}"></td>
                    @if($schedule->hasPractical())
                        <td><input type="number" step="any" class="js-practical" data-student="{{ $row['student']->id }}"
                                   name="practical[{{ $row['student']->id }}]" value="{{ $row['practical'] }}" style="width:100px"
                                   min="0" max="{{ $schedule->practical_full_mark }}"></td>
                        {{-- Shown, never posted: the total is the two inputs added
                             up, so it cannot drift from what is stored. --}}
                        <td class="js-total" data-student="{{ $row['student']->id }}">—</td>
                    @endif
                    <td><input type="checkbox" name="absent[{{ $row['student']->id }}]" value="1" {{ $row['absent'] ? 'checked' : '' }} style="width:auto"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.save') }}</button></div>
    </form>
    @endif
</div>

@if($schedule->hasPractical())
<script>
// Live subject total (theory + practical) as marks are typed, so the person
// entering them sees the figure the result will actually be built from.
(function () {
    function sync(id) {
        var cell = document.querySelector('.js-total[data-student="' + id + '"]');
        if (!cell) return;
        var t = document.querySelector('.js-theory[data-student="' + id + '"]');
        var p = document.querySelector('.js-practical[data-student="' + id + '"]');
        var a = parseFloat(t && t.value), b = parseFloat(p && p.value);
        var any = !isNaN(a) || !isNaN(b);
        cell.textContent = any ? ((isNaN(a) ? 0 : a) + (isNaN(b) ? 0 : b)) : '—';
    }

    document.querySelectorAll('.js-theory, .js-practical').forEach(function (el) {
        el.addEventListener('input', function () { sync(el.dataset.student); });
        sync(el.dataset.student);
    });
})();
</script>
@endif
@endif
@endsection
