@extends('layouts.admin')
@section('title', __('ui.exam_schedule'))

@section('content')
<x-ui.page-head :title="__('ui.exam_schedule')" />

<x-form method="GET" :action="route('exam.schedules.index')" :submit="__('ui.load')">
    <x-form.select name="exam_id" :label="__('ui.exams')" :options="$exams->pluck('name', 'id')" :value="$examId" col="4" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes->pluck('name', 'id')" :value="$classId" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections->pluck('name', 'id')" :value="$sectionId" col="4" />
</x-form>

@if($examId && $classId && $sectionId && $subjects->isEmpty())
    <div class="card"><x-ui.empty :text="__('a5.no_subjects_for_class')" /></div>
@endif

@if($subjects->isNotEmpty())
    @can('examination.create')
        <x-form :action="route('exam.schedules.store')" :grid="false" :submit="__('ui.save')">
            <input type="hidden" name="exam_id" value="{{ $examId }}">
            <input type="hidden" name="class_id" value="{{ $classId }}">
            <input type="hidden" name="section_id" value="{{ $sectionId }}">
            @include('examination::schedules._grid', ['readonly' => false])
        </x-form>
    @else
        <div class="card">
            @include('examination::schedules._grid', ['readonly' => true])
        </div>
    @endcan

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
