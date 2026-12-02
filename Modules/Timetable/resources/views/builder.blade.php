@extends('layouts.admin')
@section('title', __('ui.timetable_builder'))

@section('content')
<x-ui.page-head :title="__('ui.timetable_builder')" />

<x-form method="GET" :action="route('timetable.builder')" :submit="__('ui.generate')" data-auto-submit>
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes->pluck('name', 'id')" :value="$classId" col="6" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections->pluck('name', 'id')" :value="$sectionId" col="6" />
</x-form>

@if($grid === null)
    <div class="card"><x-ui.empty :text="__('ui.select_class_section')" /></div>
@else
    @if(!empty($clashes))
    <div class="card">
        <x-ui.badge tone="warning">{{ __('ui.clash_warning') }}</x-ui.badge>
        <ul>
            @foreach($clashes as $c)
                <li>{{ optional($c['entry']->subject)->name }} ({{ optional($c['entry']->period)->name }}) — {{ optional($c['conflict']->schoolClass)->name }}/{{ optional($c['conflict']->section)->name }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    {{--
        Each cell holds three hidden values and one button. Rather than 3 dropdowns in every one of
        the ~50 cells (a very heavy page), a single editor below picks the subject / teacher / room
        for whichever cell was tapped. The page therefore carries three searchable dropdowns, not 150.
    --}}
    @can('timetable.edit')
    <x-form :action="route('timetable.builder.update')" method="PUT" :grid="false" :submit="__('ui.save_timetable')" id="tt-form">
    @else
    <div class="card">
    @endcan
        @can('timetable.edit')
            <input type="hidden" name="class_id" value="{{ $classId }}">
            <input type="hidden" name="section_id" value="{{ $sectionId }}">
        @endcan

        <p class="ui-head-sub" style="margin:0 0 .8rem">@can('timetable.edit'){{ __('a5.timetable_tap_hint') }}@endcan</p>

        <div class="ui-table-wrap">
            <table class="no-stack tt-grid">
                <thead>
                    <tr>
                        <th>{{ __('ui.periods') }}</th>
                        @foreach($grid['days'] as $day)
                            <th>{{ ucfirst($day) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                @foreach($grid['periods'] as $period)
                    <tr>
                        <td class="tt-period">
                            <strong>{{ $period->name }}</strong><br>
                            <small>{{ $period->timeLabel() }}</small>
                        </td>
                        @if($period->is_break)
                            <td colspan="{{ count($grid['days']) }}" class="tt-break">{{ __('ui.break') }}</td>
                        @else
                            @foreach($grid['days'] as $day)
                                @php($entry = $grid['entries']->get($period->id.'|'.$day))
                                <td class="tt-slot">
                                    <button type="button" class="tt-cell {{ $entry ? 'is-filled' : '' }}"
                                            data-title="{{ $period->name }} · {{ ucfirst($day) }}"
                                            @cannot('timetable.edit') disabled @endcannot>
                                        <span class="tt-subject">{{ $entry?->subject?->name ?? '+' }}</span>
                                        <span class="tt-meta">{{ collect([$entry?->teacher?->displayName(), $entry?->classroom?->room_no])->filter()->implode(' · ') }}</span>
                                    </button>
                                    @can('timetable.edit')
                                        <input type="hidden" data-f="subject_id" name="entries[{{ $period->id }}][{{ $day }}][subject_id]" value="{{ $entry?->subject_id }}">
                                        <input type="hidden" data-f="teacher_id" name="entries[{{ $period->id }}][{{ $day }}][teacher_id]" value="{{ $entry?->teacher_id }}">
                                        <input type="hidden" data-f="classroom_id" name="entries[{{ $period->id }}][{{ $day }}][classroom_id]" value="{{ $entry?->classroom_id }}">
                                    @endcan
                                </td>
                            @endforeach
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @can('timetable.edit')
    </x-form>
    @else
    </div>
    @endcan

    @can('timetable.edit')
    {{-- The one slot editor (outside the form: its fields are never posted, only copied into the cell). --}}
    <div class="tt-sheet" id="tt-sheet" hidden role="dialog" aria-modal="false" aria-labelledby="tt-sheet-title">
        <div class="tt-sheet-box">
            <h3 id="tt-sheet-title"></h3>
            <div class="es-form-grid">
                <x-form.select name="tt_subject" :label="__('ui.subject')" :options="$subjects->pluck('name', 'id')" col="4" />
                <x-form.select name="tt_teacher" :label="__('ui.teacher')" :options="$teachers->mapWithKeys(fn ($t) => [$t->id => $t->displayName()])" col="4" />
                <x-form.select name="tt_room" :label="__('ui.room')" :options="$rooms->pluck('room_no', 'id')" col="4" />
            </div>
            <div class="es-form-actions">
                <button type="button" class="btn" data-tt="apply"><i class="fa-solid fa-check" aria-hidden="true"></i>{{ __('a5.apply') }}</button>
                <button type="button" class="btn btn-danger" data-tt="clear"><i class="fa-solid fa-eraser" aria-hidden="true"></i>{{ __('a5.clear_slot') }}</button>
                <button type="button" class="btn btn-ghost" data-tt="close">{{ __('ui.cancel') }}</button>
            </div>
        </div>
    </div>

    <style>
        .tt-grid .tt-slot{ padding:.3rem; min-width:7.5rem; }
        .tt-cell{ display:flex; flex-direction:column; align-items:flex-start; gap:.1rem; width:100%; min-height:3rem; padding:.4rem .55rem; text-align:start;
                  border:1px dashed var(--border); border-radius:9px; background:var(--surface-2); color:var(--muted); font:inherit; cursor:pointer; }
        .tt-cell.is-filled{ border-style:solid; background:var(--primary-soft); color:var(--text); }
        .tt-cell:hover:not(:disabled){ border-color:var(--primary); }
        .tt-cell.is-active{ outline:2px solid var(--primary); outline-offset:1px; }
        .tt-subject{ font-weight:600; font-size:.85rem; }
        .tt-meta{ font-size:.72rem; color:var(--muted); }
        .tt-break{ text-align:center; color:var(--muted); font-style:italic; }
        .tt-sheet{ position:fixed; inset-inline:0; bottom:0; z-index:1500; display:flex; justify-content:center; padding:.75rem;
                   pointer-events:none; }
        .tt-sheet[hidden]{ display:none; }
        .tt-sheet-box{ pointer-events:auto; width:min(760px,100%); background:var(--surface); border:1px solid var(--border); border-radius:16px;
                       box-shadow:var(--shadow-lg); padding:1rem 1.2rem; max-height:85vh; overflow:auto; }
        .tt-sheet-box h3{ margin:0 0 .2rem; font-size:1rem; }
    </style>
    <script>
    (function () {
        var sheet = document.getElementById('tt-sheet');
        var form = document.getElementById('tt-form');
        if (!sheet || !form) return;
        var title = document.getElementById('tt-sheet-title');
        var fields = {
            subject_id: sheet.querySelector('[name="tt_subject"]'),
            teacher_id: sheet.querySelector('[name="tt_teacher"]'),
            classroom_id: sheet.querySelector('[name="tt_room"]')
        };
        var current = null;

        function input(btn, f) { return btn.parentNode.querySelector('[data-f="' + f + '"]'); }
        function label(select) {
            var o = select.options[select.selectedIndex];
            return o && o.value ? o.text.trim() : '';
        }
        function paint(btn) {
            var subj = fields.subject_id, teach = fields.teacher_id, room = fields.classroom_id;
            // Re-read the three values from the hidden inputs to name them (the dropdowns hold the full lists).
            var s = optionText(subj, input(btn, 'subject_id').value);
            var t = optionText(teach, input(btn, 'teacher_id').value);
            var r = optionText(room, input(btn, 'classroom_id').value);
            btn.querySelector('.tt-subject').textContent = s || '+';
            btn.querySelector('.tt-meta').textContent = [t, r].filter(Boolean).join(' · ');
            btn.classList.toggle('is-filled', !!s);
        }
        function optionText(select, value) {
            if (!value) return '';
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].value === String(value)) return select.options[i].text.trim();
            }
            return '';
        }
        function close() {
            sheet.hidden = true;
            if (current) current.classList.remove('is-active');
            current = null;
        }
        function open(btn) {
            if (current) current.classList.remove('is-active');
            current = btn;
            btn.classList.add('is-active');
            title.textContent = btn.dataset.title;
            Object.keys(fields).forEach(function (f) { fields[f].value = input(btn, f).value; });
            sheet.hidden = false;
        }

        form.addEventListener('click', function (e) {
            var btn = e.target.closest('.tt-cell');
            if (btn && !btn.disabled) open(btn);
        });
        sheet.addEventListener('click', function (e) {
            var act = e.target.closest('[data-tt]');
            if (!act || !current) { if (act && act.dataset.tt === 'close') close(); return; }
            if (act.dataset.tt === 'apply') {
                Object.keys(fields).forEach(function (f) { input(current, f).value = fields[f].value; });
                // A teacher / room without a subject means nothing: an empty subject clears the slot.
                if (!fields.subject_id.value) { input(current, 'teacher_id').value = ''; input(current, 'classroom_id').value = ''; }
                paint(current);
            } else if (act.dataset.tt === 'clear') {
                Object.keys(fields).forEach(function (f) { input(current, f).value = ''; });
                paint(current);
            }
            close();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden && !document.querySelector('.es-select-panel.is-open')) close(); });
    })();
    </script>
    @endcan
@endif
@endsection
