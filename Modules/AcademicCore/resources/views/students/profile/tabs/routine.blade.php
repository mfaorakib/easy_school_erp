@if(empty($d['record']))
    <div class="card"><x-ui.empty :text="__('p5.not_enrolled_year')" icon="fa-table-cells" /></div>
@else
@php
    $year = $d['year'];
    $record = $d['record'];
    $periods = $d['periods'];
    $days = $d['days'];
    $cells = $d['cells'];
    $focusDay = $d['focusDay'];
    $canPrintPdf = $ctx->isActiveYear() && Route::has('printing.class_routine.generate') && auth()->user()?->can('printing.use');
@endphp

<div class="card sp-routine-card">
    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;margin-bottom:.75rem">
        <h3 class="sp-sec-title" style="margin:0">
            <i class="fa-solid fa-table-cells" aria-hidden="true"></i> {{ __('p5.weekly_routine') }}
            <span class="ui-cell-sub">· {{ $ctx->className($record->class_id) }} · {{ $ctx->sectionName($record->section_id) }} · {{ $year->title }}</span>
        </h3>
        <div class="no-print" style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button type="button" class="btn btn-ghost btn-sm" onclick="document.body.classList.add('sp-print-routine');window.print();">
                <i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p5.print_routine') }}
            </button>
            @if($canPrintPdf)
                <form method="POST" action="{{ route('printing.class_routine.generate', ['format' => 'pdf']) }}" target="_blank" style="display:inline;margin:0">
                    @csrf
                    <input type="hidden" name="class_id" value="{{ $record->class_id }}">
                    <input type="hidden" name="section_id" value="{{ $record->section_id }}">
                    <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p5.routine_pdf') }}</button>
                </form>
            @endif
        </div>
    </div>

    {{-- which date's substitute teachers to mark on the grid --}}
    <form method="GET" action="{{ route('academic.students.show', $student) }}" class="ui-filter no-print" data-auto-submit style="margin-bottom:.75rem">
        <input type="hidden" name="tab" value="routine">
        <input type="hidden" name="year" value="{{ $ctx->yearId }}">
        <label for="sp-routine-date" style="font-weight:600">{{ __('p5.routine_date') }}</label>
        <input id="sp-routine-date" type="date" name="date" value="{{ $d['focusDate']?->toDateString() }}" min="{{ $d['dateMin'] }}" max="{{ $d['dateMax'] }}">
    </form>

    {{-- shown on paper only --}}
    <div class="sp-print-only" style="margin-bottom:.75rem">
        <strong>{{ $student->full_name }}</strong> · {{ __('p5.admission_no') }} {{ $student->admission_no }}
        · {{ $ctx->className($record->class_id) }} / {{ $ctx->sectionName($record->section_id) }} · {{ __('p5.roll') }} {{ $record->roll_no ?? '—' }} · {{ $year->title }}
    </div>

    @if(! $d['hasEntries'])
        <x-ui.empty :text="__('p5.no_routine')" icon="fa-table-cells" />
    @else
        <div class="ui-table-wrap">
            <table class="no-stack sp-grid">
                <thead>
                    <tr>
                        <th>{{ __('p5.period') }}</th>
                        @foreach($days as $day)
                            <th class="{{ $focusDay === $day ? 'is-today' : '' }}">{{ __('p5.day_'.$day) }}@if($focusDay === $day) <small>· {{ $d['focusIsToday'] ? __('p5.today') : $d['focusDate']->format('d M') }}</small>@endif</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                @foreach($periods as $period)
                    @if($period->is_break)
                        <tr class="is-break"><td><strong>{{ $period->name }}</strong><span class="sub" dir="ltr">{{ $period->timeLabel() }}</span></td><td colspan="{{ count($days) }}">{{ __('p5.break') }}</td></tr>
                    @else
                        <tr>
                            <td><strong>{{ $period->name }}</strong><span class="sub" dir="ltr">{{ $period->timeLabel() }}</span></td>
                            @foreach($days as $day)
                                @php($cell = $cells[$period->id.'|'.$day] ?? null)
                                <td class="{{ $focusDay === $day ? 'is-today' : '' }}">
                                    @if($cell === null)
                                        <span class="free">{{ __('p5.free') }}</span>
                                    @else
                                        <strong>{{ $cell['subject'] }}</strong>
                                        @if($cell['covered_by'])
                                            <span class="sub is-sub"><i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i> {{ __('p5.covered_by', ['name' => $cell['covered_by']]) }}</span>
                                        @elseif($cell['teacher'])
                                            <span class="sub">{{ $cell['teacher'] }}</span>
                                        @endif
                                        @if($cell['room'])<span class="sub"><i class="fa-solid fa-door-open" aria-hidden="true"></i> {{ $cell['room'] }}</span>@endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </div>
        @if($d['hiddenCount'] > 0)<p class="sp-note">{{ __('p5.other_group_hidden', ['n' => $d['hiddenCount']]) }}</p>@endif
    @endif
</div>

<div class="sp-split">
    <div class="card">
        <h3 class="sp-sec-title"><i class="fa-solid fa-user-tie" aria-hidden="true"></i> {{ __('p5.class_teacher') }}</h3>
        @if($d['classTeachers'])
            <ul class="sp-list">@foreach($d['classTeachers'] as $name)<li><b>{{ $name }}</b></li>@endforeach</ul>
        @else
            <x-ui.empty :text="__('p5.no_class_teacher')" icon="fa-user-tie" />
        @endif
    </div>
    <div class="card">
        <h3 class="sp-sec-title"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p5.enrolment') }}</h3>
        <ul class="sp-list">
            <li><span>{{ __('p5.academic_year') }}</span><b>{{ $year->title }}</b></li>
            <li><span>{{ __('p5.class') }}</span><b>{{ $ctx->className($record->class_id) }}</b></li>
            <li><span>{{ __('p5.section') }}</span><b>{{ $ctx->sectionName($record->section_id) }}</b></li>
            <li><span>{{ __('p5.roll') }}</span><b>{{ $record->roll_no ?? '—' }}</b></li>
        </ul>
    </div>
</div>

<x-ui.table :title="__('p5.my_subjects')" :empty="__('p5.no_subjects')">
    <x-slot:head>
        <th>{{ __('p5.subject') }}</th><th>{{ __('p5.code') }}</th><th>{{ __('p5.teacher') }}</th><th>{{ __('p5.stream') }}</th><th class="col-num">{{ __('p5.periods_per_week') }}</th>
    </x-slot:head>
    @foreach($d['subjects'] as $s)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $s['name'] }}</div></td>
            <td>{{ $s['code'] ?: '—' }}</td>
            <td>{{ $s['teacher'] ?: '—' }}</td>
            <td>{{ $s['group'] ?: '—' }}</td>
            <td class="col-num">{{ $s['periods'] }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<script>
    window.addEventListener('afterprint', function () { document.body.classList.remove('sp-print-routine'); });
</script>
@endif
