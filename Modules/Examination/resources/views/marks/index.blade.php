@extends('layouts.admin')
@section('title', __('ui.marks_entry'))

@section('content')
<x-ui.page-head :title="__('ui.marks_entry')" :subtitle="$restricted ? __('a5.marks_only_yours') : null" />

<x-form method="GET" :action="route('exam.marks.index')" :submit="__('ui.load')" data-auto-submit>
    <x-form.select name="exam_id" :label="__('ui.exams')" :options="$exams->pluck('name', 'id')" :value="$examId" col="3" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes->pluck('name', 'id')" :value="$classId" col="3" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections->pluck('name', 'id')" :value="$sectionId" col="3" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects->pluck('subject.name', 'subject_id')" :value="$subjectId" col="3" />
</x-form>

@if($examId && $classId && $sectionId && $subjects->isEmpty())
    <div class="card"><x-ui.empty :text="$restricted ? __('a5.marks_no_subjects_yours') : __('a5.marks_no_schedule')" /></div>
@endif

@if($subjectId && $schedule)
<div class="card">
    <div class="ui-head-actions" style="margin-bottom:.9rem">
        <x-ui.badge tone="info">{{ __('ui.theory_marks') }}: {{ (int) $schedule->full_mark }}</x-ui.badge>
        <x-ui.badge tone="muted">{{ __('ui.pass_mark') }}: {{ (int) $schedule->pass_mark }}</x-ui.badge>
        @if($schedule->hasPractical())
            <x-ui.badge tone="info">{{ __('ui.practical') }}: {{ (int) $schedule->practical_full_mark }}</x-ui.badge>
            <x-ui.badge tone="muted">{{ __('ui.practical') }} {{ __('ui.pass_mark') }}: {{ (int) $schedule->practical_pass_mark }}</x-ui.badge>
            <x-ui.badge tone="success">{{ __('ui.total') }}: {{ (int) $schedule->combinedFullMark() }}</x-ui.badge>
        @endif
    </div>
    @if($schedule->exam_date)
        <p class="ui-head-sub" style="margin:0">
            {{ $schedule->exam_date->format('d M Y') }}
            @if($schedule->start_time) · {{ \App\Support\ExamTime::range($schedule->start_time, $schedule->end_time) }}@endif
            @if($schedule->durationMinutes()) · {{ \App\Support\ExamTime::duration($schedule->durationMinutes()) }}@endif
            @if($schedule->room) · {{ __('ui.room') }} {{ $schedule->room }}@endif
        </p>
    @endif
</div>

@if(empty($roster))
    <div class="card"><x-ui.empty :text="__('a5.no_live_students')" /></div>
@else
<x-form :action="route('exam.marks.store')" :grid="false" :submit="__('ui.save')">
    <input type="hidden" name="exam_id" value="{{ $examId }}">
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
    <input type="hidden" name="subject_id" value="{{ $subjectId }}">
    <div class="ui-table-wrap">
    <table>
        <thead><tr>
            <th class="col-fit col-sl">#</th>
            <th>{{ __('ui.roll') }}</th><th>{{ __('ui.name') }}</th>
            <th>@if($schedule->hasPractical()){{ __('ui.theory_marks') }}@else{{ __('ui.marks') }}@endif</th>
            @if($schedule->hasPractical())<th>{{ __('ui.practical_marks') }}</th><th class="col-num">{{ __('ui.total') }}</th>@endif
            <th>{{ __('ui.absent') }}</th>
        </tr></thead>
        <tbody>
        @foreach($roster as $row)
            @php($sid = $row['student']->id)
            <tr>
                <td class="col-fit col-sl" data-label="#">{{ $loop->iteration }}</td>
                <td>{{ $row['roll_no'] ?? '—' }}</td>
                <td>{{ $row['student']->full_name }}</td>
                <td>
                    <input type="number" step="0.01" class="js-theory" data-student="{{ $sid }}"
                           name="marks[{{ $sid }}]" value="{{ old("marks.$sid", $row['marks']) }}"
                           min="0" max="{{ $schedule->full_mark }}" aria-label="{{ __('ui.marks') }}: {{ $row['student']->full_name }}">
                    @error("marks.$sid")<p class="es-error" role="alert">{{ $message }}</p>@enderror
                </td>
                @if($schedule->hasPractical())
                    <td>
                        <input type="number" step="0.01" class="js-practical" data-student="{{ $sid }}"
                               name="practical[{{ $sid }}]" value="{{ old("practical.$sid", $row['practical']) }}"
                               min="0" max="{{ $schedule->practical_full_mark }}" aria-label="{{ __('ui.practical_marks') }}: {{ $row['student']->full_name }}">
                        @error("practical.$sid")<p class="es-error" role="alert">{{ $message }}</p>@enderror
                    </td>
                    {{-- Shown, never posted: the total is the two inputs added
                         up, so it cannot drift from what is stored. --}}
                    <td class="js-total col-num" data-student="{{ $sid }}">—</td>
                @endif
                <td>
                    <label class="es-check" style="margin:0">
                        <input type="checkbox" name="absent[{{ $sid }}]" value="1" {{ old("absent.$sid", $row['absent']) ? 'checked' : '' }}>
                        <span>{{ __('ui.absent') }}</span>
                    </label>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</x-form>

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
@endif
@endsection
