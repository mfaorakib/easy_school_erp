@extends('layouts.admin')
@section('title', __('ui.lessons'))

@section('content')
<x-ui.page-head :title="($lesson->exists ? __('ui.edit') : __('ui.add')).' — '.__('a5.lesson')" :back="route('lesson.lessons.index')" />

<x-form :action="$lesson->exists ? route('lesson.lessons.update', $lesson) : route('lesson.lessons.store')"
        :method="$lesson->exists ? 'PUT' : 'POST'" :model="$lesson" :cancel="route('lesson.lessons.index')" id="lesson-form">
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" required col="4" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" required col="4" />
    <x-form.select name="teacher_id" :label="__('a5.teacher_optional')" :options="$teachers" :hint="__('a5.teacher_hint')" col="6" />
    <x-form.input name="title" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.input name="lesson_date" :label="__('ui.date')" type="date" min="2000-01-01" max="2100-12-31" col="6" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="4" maxlength="5000" />
</x-form>

<script>
// A teacher can only be named on a lesson for a subject they are assigned to teach in the chosen
// class and section: grey out the others as the three pickers change (the server enforces it too).
(function () {
    var taught = @json($taught);
    var form = document.getElementById('lesson-form');
    if (!form) return;
    var cls = form.querySelector('[name="class_id"]'), sec = form.querySelector('[name="section_id"]'),
        sub = form.querySelector('[name="subject_id"]'), teacher = form.querySelector('[name="teacher_id"]');
    if (!cls || !sec || !sub || !teacher) return;

    function refresh() {
        var key = [cls.value, sec.value, sub.value].join('-');
        var ready = cls.value && sec.value && sub.value;
        Array.prototype.forEach.call(teacher.options, function (o) {
            if (!o.value) return;
            o.disabled = !!ready && !((taught[o.value] || []).indexOf(key) !== -1);
        });
        var cur = teacher.options[teacher.selectedIndex];
        if (cur && cur.value && cur.disabled) teacher.value = '';
    }
    [cls, sec, sub].forEach(function (el) { el.addEventListener('change', refresh); });
    refresh();
})();
</script>
@endsection
