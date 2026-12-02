@extends('layouts.admin')
@section('title', $editing ? __('p7.title_edit') : __('p7.title_record'))

@section('content')
<x-ui.page-head :title="$editing ? __('p7.title_edit') : __('p7.title_record')" :subtitle="$scoped ? __('p7.record_hint_own') : __('p7.record_hint_all')" :back="route('homework.notebook.index')" />

@if($noStaff)
    <div class="card"><x-ui.empty :text="__('p7.err_no_staff')" /></div>
@elseif($noAssignments)
    <div class="card"><x-ui.empty :text="__('p7.no_assignments')" /></div>
@else

{{-- 1. Which check: a filter (GET) on a new check; fixed facts on an existing one. --}}
@if($editing)
    <x-ui.detail :items="[
        __('ui.teacher') => $check->teacher?->displayName(),
        __('ui.class') => $check->schoolClass?->name,
        __('ui.section') => $check->section?->name,
        __('ui.subject') => $check->subject?->name,
    ]" />
@else
    <x-form method="GET" :action="route('homework.notebook.create')" :submit="__('ui.load')" data-auto-submit>
        <x-form.input type="date" name="date" :label="__('ui.date')" :value="$sel['date']" :min="$minDate" :max="$maxDate" col="3" />
        <x-form.select name="kind" :label="__('p7.kind')" :options="$kinds" :value="$sel['kind']" :blank="false" col="3" />
        @unless($scoped)
            <x-form.select name="teacher_id" :label="__('p7.checked_by')" :options="$teachers" :value="$sel['teacher_id']" :placeholder="__('p7.pick_teacher')" col="6" />
        @endunless
        <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" :value="$sel['class_id']" :placeholder="__('p7.pick_class')" col="4" />
        <x-form.select name="section_id" :label="__('ui.section')" :options="$sections" :value="$sel['section_id']" :placeholder="__('p7.pick_section')" col="4" />
        <x-form.select name="subject_id" :label="__('ui.subject')" :options="$subjects" :value="$sel['subject_id']" :placeholder="__('p7.pick_subject')" col="4" />
    </x-form>
@endif

{{-- 2. The check itself. --}}
@if($roster === null)
    <div class="card"><x-ui.empty :text="__('p7.pick_to_load')" icon="fa-clipboard-check" /></div>
@elseif($roster->isEmpty())
    <div class="card"><x-ui.empty :text="__('p7.err_no_students')" /></div>
@else
    @if($duplicate)
        <div class="es-form-errors" role="alert">
            <strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ __('p7.err_duplicate') }}</strong>
            @if($scoped || auth()->user()->can('homework.view'))
                <a href="{{ route('homework.notebook.show', $duplicate) }}">{{ __('p7.open_existing') }}</a>
            @endif
        </div>
    @endif

    @php
        $total = $editing ? ($rows->isNotEmpty() ? $roster->count() : (int) $check->total_students) : $roster->count();
        $hasRows = $rows->isNotEmpty();
    @endphp

    <style>
        .nb-tools{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem 1rem;margin:.2rem 0 .8rem}
        .nb-count{font-size:.95rem;font-weight:700}
        .nb-count b{font-variant-numeric:tabular-nums}
        .nb-list{--nb-cols:minmax(0,2.2fr) 9.5rem minmax(0,1.6fr);display:flex;flex-direction:column;gap:.35rem;margin-bottom:.5rem}
        .nb-list.nb-extra{--nb-cols:minmax(0,2.2fr) 9.5rem minmax(0,1.6fr) 5.5rem 5rem}
        .nb-head,.nb-row{display:grid;grid-template-columns:var(--nb-cols);gap:.5rem;align-items:center}
        .nb-head{padding:.2rem .7rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
        .nb-row{padding:.45rem .7rem;border:1px solid var(--border);border-radius:10px;background:var(--surface)}
        .nb-row.is-off{background:var(--surface-2)}
        .nb-who{display:flex;align-items:center;gap:.6rem;min-width:0}
        .nb-no{flex:0 0 1.8rem;font-size:.8rem;color:var(--muted);font-variant-numeric:tabular-nums}
        .nb-row input,.nb-row select{width:100%;margin:0;min-width:0}
        .nb-list:not(.nb-extra) .nb-x{display:none}
        .nb-err{grid-column:1/-1;margin:0}
        @media screen and (max-width:720px){
            .nb-head{display:none}
            .nb-list,.nb-list.nb-extra{--nb-cols:1fr 1fr}
            .nb-who,.nb-row .nb-remark,.nb-err{grid-column:1/-1}
            .nb-list.nb-extra .nb-row{grid-template-columns:1fr 1fr 1fr}
            .nb-list.nb-extra .nb-row .nb-st{grid-column:1/-1}
            .nb-list.nb-extra .nb-row .nb-x{grid-column:span 1}
        }
    </style>

    <x-form :action="$editing ? route('homework.notebook.update', $check) : route('homework.notebook.store')"
            :method="$editing ? 'PUT' : 'POST'" :model="$check" :cancel="route('homework.notebook.index')" :grid="false"
            data-nb-root :submit="$editing ? __('ui.update') : __('p7.save_check')">
        @unless($editing)
            <input type="hidden" name="teacher_id" value="{{ $sel['teacher_id'] }}">
            <input type="hidden" name="class_id" value="{{ $sel['class_id'] }}">
            <input type="hidden" name="section_id" value="{{ $sel['section_id'] }}">
            <input type="hidden" name="subject_id" value="{{ $sel['subject_id'] }}">
            <input type="hidden" name="check_date" value="{{ $sel['date'] }}">
            <input type="hidden" name="kind" value="{{ $sel['kind'] }}">
        @endunless

        <div class="es-form-grid">
            @if($editing)
                <x-form.input type="date" name="check_date" :label="__('ui.date')" :value="$check->check_date?->format('Y-m-d')" :min="$minDate" :max="$maxDate" required col="4" />
                <x-form.select name="kind" :label="__('p7.kind')" :options="$kinds" :value="$check->kind" :blank="false" required col="4" />
            @else
                <div class="es-field col-12"><p class="es-hint" style="margin:0"><i class="fa-regular fa-calendar" aria-hidden="true"></i>
                    {{ \Illuminate\Support\Carbon::parse($sel['date'])->format('d M Y') }} · {{ $kinds[$sel['kind']] ?? '' }}</p></div>
            @endif

            <x-form.radio name="mode" :label="__('p7.how')" :value="$mode" col="12"
                          :options="['detail' => __('p7.mode_detail'), 'quick' => __('p7.mode_quick')]" data-nb-mode />
        </div>

        {{-- Quick count: one number for the whole section, no per-student rows. --}}
        <div data-nb-quick @if($mode !== 'quick') hidden @endif>
            <div class="es-form-grid">
                <x-form.input type="number" name="checked_count" :label="__('p7.checked_count')" min="0" :max="$total" step="1"
                              :value="$editing && ! $hasRows ? $check->checked_count : null" :hint="__('p7.quick_hint', ['total' => $total])" col="4" />
            </div>
        </div>

        {{-- Per student: the count is worked out from the rows. --}}
        <div data-nb-detail @if($mode !== 'detail') hidden @endif>
            <div class="nb-tools">
                <button type="button" class="btn btn-sm btn-ghost" data-nb-all="checked"><i class="fa-solid fa-check-double" aria-hidden="true"></i>{{ __('p7.mark_all_checked') }}</button>
                <span class="nb-count" role="status">{{ __('p7.checked') }}: <b data-nb-n>0</b> / {{ $roster->count() }}</span>
                <label class="es-check" style="margin:0"><input type="checkbox" data-nb-extra-toggle @checked($rows->contains(fn ($r) => $r->marks !== null || filled($r->grade)))><span>{{ __('p7.record_marks') }}</span></label>
            </div>

            <div class="nb-list" data-nb-list>
                <div class="nb-head" aria-hidden="true">
                    <span>{{ __('ui.student') }}</span><span>{{ __('ui.status') }}</span><span>{{ __('p7.remark') }}</span>
                    <span class="nb-x">{{ __('ui.marks') }}</span><span class="nb-x">{{ __('ui.grade') }}</span>
                </div>
                @foreach($roster as $item)
                    @php
                        $sid = $item['student']->id;
                        $row = $rows->get($sid);
                        $status = old("status.$sid", $row?->status ?? 'checked');
                    @endphp
                    <div class="nb-row {{ in_array($status, \Modules\Homework\Models\NotebookCheckStudent::COUNTED, true) ? '' : 'is-off' }}">
                        <div class="nb-who">
                            <span class="nb-no">{{ $loop->iteration }}</span>
                            <div style="min-width:0">
                                <div class="ui-cell-title">{{ $item['student']->full_name }}</div>
                                <div class="ui-cell-sub">@if($item['roll_no'] !== null){{ __('ui.roll') }} {{ $item['roll_no'] }}@endif @if($item['student']->admission_no) · {{ $item['student']->admission_no }}@endif</div>
                            </div>
                        </div>
                        <select name="status[{{ $sid }}]" class="nb-st" data-native data-nb-status aria-label="{{ __('ui.status') }}: {{ $item['student']->full_name }}">
                            @foreach($statuses as $value => $text)
                                <option value="{{ $value }}" @selected($status === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                        <input type="text" class="nb-remark" name="remark[{{ $sid }}]" maxlength="255" value="{{ old("remark.$sid", $row?->remark) }}"
                               placeholder="{{ __('p7.remark') }}" aria-label="{{ __('p7.remark') }}: {{ $item['student']->full_name }}">
                        <input type="number" class="nb-x" name="marks[{{ $sid }}]" min="0" max="1000" step="0.01" value="{{ old("marks.$sid", $row?->marks !== null ? (0 + $row->marks) : '') }}"
                               placeholder="{{ __('ui.marks') }}" aria-label="{{ __('ui.marks') }}: {{ $item['student']->full_name }}">
                        <input type="text" class="nb-x" name="grade[{{ $sid }}]" maxlength="10" value="{{ old("grade.$sid", $row?->grade) }}"
                               placeholder="{{ __('ui.grade') }}" aria-label="{{ __('ui.grade') }}: {{ $item['student']->full_name }}">
                        @foreach(['status', 'remark', 'marks', 'grade'] as $f)
                            @error("$f.$sid")<p class="es-error nb-err" role="alert">{{ $message }}</p>@enderror
                        @endforeach
                    </div>
                @endforeach
            </div>
            <p class="es-hint">{{ __('p7.status_hint') }}</p>
        </div>

        <div class="es-form-grid">
            <x-form.textarea name="remarks" :label="__('p7.remarks')" rows="2" maxlength="500" :value="$check->remarks" />
        </div>
    </x-form>

    @push('scripts')
    <script>
    (function () {
        var COUNTED = ['checked', 'incomplete'];

        function refresh(root) {
            if (!root) return;
            var n = 0;
            root.querySelectorAll('[data-nb-status]').forEach(function (s) {
                var on = COUNTED.indexOf(s.value) !== -1;
                if (on) n++;
                var row = s.closest('.nb-row');
                if (row) row.classList.toggle('is-off', !on);
            });
            var out = root.querySelector('[data-nb-n]');
            if (out) out.textContent = n;
        }

        function panels(root) {
            var picked = root.querySelector('input[data-nb-mode]:checked');
            var detail = !picked || picked.value === 'detail';
            var d = root.querySelector('[data-nb-detail]'), q = root.querySelector('[data-nb-quick]');
            if (d) d.hidden = !detail;
            if (q) q.hidden = detail;
        }

        function extras(root) {
            var t = root.querySelector('[data-nb-extra-toggle]'), list = root.querySelector('[data-nb-list]');
            if (t && list) list.classList.toggle('nb-extra', t.checked);
        }

        function init() {
            var root = document.querySelector('[data-nb-root]');
            if (!root) return;
            panels(root); extras(root); refresh(root);
        }

        if (!window.__nbBound) {
            window.__nbBound = true;
            document.addEventListener('change', function (e) {
                var root = e.target.closest && e.target.closest('[data-nb-root]');
                if (!root) return;
                if (e.target.matches('[data-nb-status]')) refresh(root);
                if (e.target.matches('input[data-nb-mode]')) panels(root);
                if (e.target.matches('[data-nb-extra-toggle]')) extras(root);
            });
            document.addEventListener('click', function (e) {
                var btn = e.target.closest && e.target.closest('[data-nb-all]');
                if (!btn) return;
                var root = btn.closest('[data-nb-root]');
                root.querySelectorAll('[data-nb-status]').forEach(function (s) { s.value = btn.getAttribute('data-nb-all'); });
                refresh(root);
            });
            document.addEventListener('turbo:load', init);
        }
        init();
    })();
    </script>
    @endpush
@endif
@endif
@endsection
