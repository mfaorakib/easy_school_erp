@php
    $rec = $d['record'];
    $guardian = $student->guardian;
    $tabUrl = fn (string $key) => route('academic.students.show', ['student' => $student, 'tab' => $key] + $ctx->carry());
    $statusLabel = fn ($code) => __('p5.att_'.$code);
@endphp

<div class="card">
    <h3 class="sp-sec-title">{{ __('p5.personal') }}</h3>
    <dl class="ui-dl">
        <div><dt>{{ __('p5.admission_date') }}</dt><dd>{{ optional($student->admission_date)->format('d M Y') ?? '—' }}</dd></div>
        @if(! $ctx->isAllYears())
            <div><dt>{{ __('p5.academic_year') }}</dt><dd>{{ $ctx->yearTitle($ctx->yearId) }}</dd></div>
            <div><dt>{{ __('p5.class') }}</dt><dd>{{ $rec ? $ctx->className($rec->class_id) : '—' }}</dd></div>
            <div><dt>{{ __('p5.section') }}</dt><dd>{{ $rec ? $ctx->sectionName($rec->section_id) : '—' }}</dd></div>
            <div><dt>{{ __('p5.roll') }}</dt><dd>{{ $rec?->roll_no ?? '—' }}</dd></div>
        @endif
        <div><dt>{{ __('p5.gender') }}</dt><dd>{{ $student->gender?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('p5.date_of_birth') }}</dt><dd>{{ optional($student->date_of_birth)->format('d M Y') ?? '—' }}</dd></div>
        <div><dt>{{ __('p5.mobile') }}</dt><dd dir="ltr">{{ $student->mobile ?: '—' }}</dd></div>
        <div><dt>{{ __('p5.email') }}</dt><dd>{{ $student->email ?: '—' }}</dd></div>
        <div><dt>{{ __('p5.birth_registration_no') }}</dt><dd>{{ $student->birth_registration_no ?: '—' }}</dd></div>
        <div><dt>{{ __('p5.previous_school') }}</dt><dd>{{ $student->previous_school ?: '—' }}</dd></div>
        <div><dt>{{ __('p5.father') }}</dt><dd>{{ $guardian?->father_name ?: '—' }}@if($guardian?->father_mobile) <span dir="ltr" class="ui-cell-sub">· {{ $guardian->father_mobile }}</span>@endif</dd></div>
        <div><dt>{{ __('p5.mother') }}</dt><dd>{{ $guardian?->mother_name ?: '—' }}@if($guardian?->mother_mobile) <span dir="ltr" class="ui-cell-sub">· {{ $guardian->mother_mobile }}</span>@endif</dd></div>
        <div><dt>{{ __('p5.guardian') }}</dt><dd>{{ $guardian?->guardian_name ?: '—' }}@if($guardian?->guardian_relation) <span class="ui-cell-sub">({{ $guardian->guardian_relation }})</span>@endif</dd></div>
        <div><dt>{{ __('p5.guardian_mobile') }}</dt><dd dir="ltr">{{ $guardian?->guardian_mobile ?: '—' }}</dd></div>
        <div class="is-wide"><dt>{{ __('p5.current_address') }}</dt><dd>{{ $student->current_address ?: '—' }}</dd></div>
        <div class="is-wide"><dt>{{ __('p5.permanent_address') }}</dt><dd>{{ $student->permanent_address ?: '—' }}</dd></div>
    </dl>
</div>

<div class="sp-split">
    @if($d['today'] !== null)
        <div class="card">
            <h3 class="sp-sec-title"><i class="fa-solid fa-chalkboard" aria-hidden="true"></i> {{ __('p5.todays_classes') }} <span class="ui-cell-sub">· {{ __('p5.day_'.$d['today']['day']) }}</span></h3>
            @if($d['today']['rows']->isEmpty())
                <x-ui.empty :text="__('p5.no_classes_today')" icon="fa-mug-hot" />
            @else
                <ul class="sp-list">
                    @foreach($d['today']['rows'] as $row)
                        <li>
                            <span><b>{{ $row['subject'] }}</b>@if($row['teacher'])<div class="sub">{{ $row['teacher'] }}</div>@endif</span>
                            <span class="sub" dir="ltr">{{ $row['period']?->timeLabel() ?? '—' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="sp-note"><a href="{{ $tabUrl('routine') }}">{{ __('p5.open_routine') }} →</a></p>
        </div>
    @endif

    @if($d['recentAttendance'] !== null)
        <div class="card">
            <h3 class="sp-sec-title"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> {{ __('p5.recent_attendance') }}</h3>
            @if($d['recentAttendance']->isEmpty())
                <x-ui.empty :text="__('p5.no_attendance')" icon="fa-calendar" />
            @else
                <div class="sp-dots">
                    @foreach($d['recentAttendance'] as $a)
                        <span class="sp-dot st-{{ $a['status'] }}" title="{{ $a['date'] }} — {{ $statusLabel($a['status']) }}">{{ $a['status'] }}</span>
                    @endforeach
                </div>
                <div class="sp-legend">
                    @foreach(\Modules\AcademicCore\Services\StudentProfile\AttendanceTab::CODES as $c)
                        <span><i class="sp-dot st-{{ $c }}"></i>{{ $statusLabel($c) }}</span>
                    @endforeach
                </div>
            @endif
            <p class="sp-note"><a href="{{ $tabUrl('attendance') }}">{{ __('p5.open_attendance') }} →</a></p>
        </div>
    @endif

    @if($d['feeYear'] !== null)
        <div class="card">
            <h3 class="sp-sec-title"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i> {{ __('p5.fees_snapshot') }}</h3>
            <ul class="sp-list">
                <li><span>{{ __('p5.billed') }}</span><b>{{ number_format($d['feeYear']['billed'], 2) }}</b></li>
                <li><span>{{ __('p5.discounts') }}</span><b>{{ number_format($d['feeYear']['discount'], 2) }}</b></li>
                <li><span>{{ __('p5.paid') }}</span><b>{{ number_format($d['feeYear']['paid'], 2) }}</b></li>
                <li><span>{{ __('p5.due') }}</span><b class="{{ $d['feeYear']['due'] > 0 ? 'col-due' : '' }}">{{ number_format($d['feeYear']['due'], 2) }}</b></li>
            </ul>
            <p class="sp-note"><a href="{{ $tabUrl('fees') }}">{{ __('p5.open_fees') }} →</a></p>
        </div>
    @endif

    @if($d['results'] !== null)
        <div class="card">
            <h3 class="sp-sec-title"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> {{ __('p5.latest_results') }}</h3>
            @if($d['results']->isEmpty())
                <x-ui.empty :text="__('p5.no_results')" icon="fa-file" />
            @else
                <ul class="sp-list">
                    @foreach($d['results'] as $row)
                        <li>
                            <span><b>{{ $row['exam'] }}</b><div class="sub">{{ $ctx->yearTitle((int) $row['result']->academic_year_id) }}</div></span>
                            <span>{{ number_format((float) $row['result']->gpa, 2) }} <x-ui.badge :tone="$row['result']->is_pass ? 'success' : 'danger'" :label="$row['result']->is_pass ? __('p5.pass') : __('p5.fail')" /></span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="sp-note"><a href="{{ $tabUrl('exams') }}">{{ __('p5.open_exams') }} →</a></p>
        </div>
    @endif
</div>
