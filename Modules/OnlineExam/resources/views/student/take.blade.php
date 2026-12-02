@extends('layouts.admin')
@section('title', $exam->title)

@section('content')
@php
    // Seconds left according to the SERVER clock at the moment this page is built; the
    // browser only counts down from here, so a wrong device clock cannot buy extra time.
    $secondsLeft = $deadline ? max(0, (int) now()->diffInSeconds($deadline, false)) : null;
@endphp

<x-ui.page-head :title="$exam->title" :subtitle="__('ui.take_exam')" :back="route('onlineexam.student.index')" />

<style>
    .oe-timer{ position:sticky; top:.5rem; z-index:20; display:flex; align-items:center; justify-content:space-between; gap:.75rem; flex-wrap:wrap;
               padding:.65rem 1rem; margin-bottom:1rem; border-radius:12px; border:1px solid var(--border); background:var(--surface); box-shadow:var(--shadow-md); }
    .oe-timer b{ font-size:1.35rem; font-variant-numeric:tabular-nums; letter-spacing:.03em; }
    .oe-timer.is-warn{ border-color:var(--danger); background:var(--danger-soft); color:var(--danger); }
    .oe-q{ margin-bottom:1rem; }
    .oe-q-head{ display:flex; align-items:flex-start; justify-content:space-between; gap:.75rem; }
    .oe-q-head h2{ margin:0; font-size:1rem; line-height:1.45; overflow-wrap:anywhere; }
    .oe-q-hint{ margin:.5rem 0 0; font-size:.78rem; color:var(--muted); }
    .oe-q .es-radio-row{ flex-direction:column; gap:.1rem; }
    .oe-q .es-radio-row label{ padding:.45rem .2rem; align-items:flex-start; width:100%; }
    .oe-q .es-radio-row input{ margin-top:.2rem; flex-shrink:0; }
    .oe-q .es-field .es-check{ margin:.35rem 0; }
</style>

@if($deadline)
    <div class="oe-timer" id="oe-timer" role="timer" data-seconds="{{ $secondsLeft }}">
        <span><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ __('a6.time_left') }}</span>
        <b id="oe-clock">--:--</b>
    </div>
@endif

<x-ui.detail>
    <div><dt>{{ __('ui.total_marks') }}</dt><dd>{{ $exam->totalMarks() + 0 }}</dd></div>
    <div><dt>{{ __('ui.questions') }}</dt><dd>{{ $exam->questions->count() }}</dd></div>
    @if($exam->duration_minutes)
        <div><dt>{{ __('a6.duration') }}</dt><dd>{{ \App\Support\ExamTime::duration((int) $exam->duration_minutes) }}</dd></div>
    @endif
    @if($exam->instruction)
        <div class="is-wide"><dt>{{ __('ui.instruction') }}</dt><dd style="font-weight:500">{{ $exam->instruction }}</dd></div>
    @endif
</x-ui.detail>

<x-form id="oe-form" :action="route('onlineexam.student.submit', $exam)" :card="false" :grid="false"
        :submit="__('ui.submit_exam')" :cancel="route('onlineexam.student.index')" :confirm="__('a6.confirm_submit')"
        data-attempt="{{ $attempt->id }}">
    @foreach($exam->questions as $q)
        @php
            $name = 'answers['.$q->id.']';
            // One right answer => pick one (radio); several right answers => tick every one that applies.
            $multi = $q->isMcq() && $q->options->where('is_correct', true)->count() > 1;
        @endphp
        <div class="card oe-q">
            <div class="oe-q-head">
                <h2>{{ $loop->iteration }}. {{ $q->question }}</h2>
                <x-ui.badge tone="info" :label="($q->marks + 0).' '.__('ui.marks')" />
            </div>

            @if($q->isMcq())
                <p class="oe-q-hint">{{ $multi ? __('a6.choose_all') : __('a6.choose_one') }}</p>
                @if($multi)
                    @foreach($q->options as $opt)
                        <x-form.checkbox :name="$name.'[options][]'" :value="$opt->id" :label="$opt->title" :unchecked="null" :checked="false" />
                    @endforeach
                @else
                    <x-form.radio :name="$name.'[options][]'" :options="$q->options->pluck('title', 'id')->all()" value="" />
                @endif
            @elseif($q->isTrueFalse())
                <x-form.radio :name="$name.'[bool]'" :options="['1' => __('ui.true'), '0' => __('ui.false')]" value="" />
            @elseif($q->isFill())
                <x-form.input :name="$name.'[text]'" maxlength="2000" value="" :placeholder="__('ui.your_answer')" />
            @endif
        </div>
    @endforeach
</x-form>

<script>
(function () {
    var form = document.getElementById('oe-form');
    var bar = document.getElementById('oe-timer');
    var storeKey = 'oe-answers-' + form.getAttribute('data-attempt');

    // --- keep what was typed if the page is reloaded / the tab is closed and reopened (resume) ---
    function save() {
        try {
            var data = {};
            new FormData(form).forEach(function (v, k) {
                if (k === '_token') { return; }
                (data[k] = data[k] || []).push(v);
            });
            localStorage.setItem(storeKey, JSON.stringify(data));
        } catch (e) {}
    }
    function restore() {
        try {
            var data = JSON.parse(localStorage.getItem(storeKey) || 'null');
            if (!data) { return; }
            form.querySelectorAll('input, textarea').forEach(function (el) {
                var vals = data[el.name];
                if (!vals || el.name === '_token' || el.name === '_method') { return; }
                if (el.type === 'checkbox' || el.type === 'radio') { el.checked = vals.indexOf(el.value) !== -1; }
                else if (el.type !== 'hidden' && el.type !== 'file') { el.value = vals[0]; }
            });
        } catch (e) {}
    }
    form.addEventListener('change', save);
    form.addEventListener('input', save);
    form.addEventListener('submit', function () { try { localStorage.removeItem(storeKey); } catch (e) {} });
    restore();

    // --- countdown: auto-submits when it reaches zero (the server enforces the same deadline) ---
    if (!bar) { return; }
    var clock = document.getElementById('oe-clock');
    var end = Date.now() + parseInt(bar.getAttribute('data-seconds'), 10) * 1000;
    var sent = false;

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
        var left = Math.max(0, Math.round((end - Date.now()) / 1000));
        var h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), s = left % 60;
        clock.textContent = (h > 0 ? h + ':' : '') + pad(m) + ':' + pad(s);
        bar.classList.toggle('is-warn', left <= 60);
        if (left === 0 && !sent) {
            sent = true;
            try { localStorage.removeItem(storeKey); } catch (e) {}
            form.submit();   // programmatic submit: skips the "are you sure" dialog
        }
    }
    tick();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
})();
</script>
@endsection
