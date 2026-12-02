@php
    $carry = $ctx->carry();
    $yearScoped = \Modules\AcademicCore\Services\StudentProfile\ProfileTabs::usesYear($tab);
    $supportsAll = \Modules\AcademicCore\Services\StudentProfile\ProfileTabs::supportsAll($tab);

    // Years worth picking: the sessions the student was enrolled in, the running one, and the one being viewed.
    $enrolledYears = $ctx->records->pluck('academic_year_id')->unique()->all();
    $yearOptions = [];
    foreach ($ctx->years as $y) {
        if (! in_array($y->id, $enrolledYears, true) && ! $y->is_active && $y->id !== $ctx->yearId) {
            continue;
        }
        $rec = $ctx->recordFor($y->id);
        $yearOptions[$y->id] = $y->title
            .($rec ? ' — '.$ctx->placement($rec) : '')
            .($y->is_active ? ' ('.__('p5.running').')' : '');
    }
    if ($supportsAll) {
        $yearOptions = ['all' => __('p5.all_years')] + $yearOptions;
    }

    $viewYear = $ctx->year();
    $viewRecord = $ctx->yearRecord;
    $notCurrent = $yearScoped && ! $ctx->isAllYears() && ! $ctx->isActiveYear();
@endphp

<nav class="sp-tabs no-print" role="tablist" aria-label="{{ __('p5.tabs') }}">
    @foreach($ctx->visibleTabs as $key)
        <a class="sp-tab {{ $key === $tab ? 'is-on' : '' }}" role="tab" aria-selected="{{ $key === $tab ? 'true' : 'false' }}"
           href="{{ route('academic.students.show', ['student' => $student, 'tab' => $key] + $carry) }}">
            <i class="fa-solid {{ \Modules\AcademicCore\Services\StudentProfile\ProfileTabs::meta($key)['icon'] }}" aria-hidden="true"></i>{{ __('p5.tab_'.$key) }}
        </a>
    @endforeach
</nav>

@if($yearScoped)
    @if($notCurrent && $viewYear)
        <div class="sp-banner" role="status">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            <div class="grow">
                <strong>{{ __('p5.viewing_past', ['year' => $viewYear->title]) }}</strong>
                @if($viewRecord)
                    · {{ __('p5.class') }} <b>{{ $ctx->className($viewRecord->class_id) }}</b>
                    · {{ __('p5.section') }} <b>{{ $ctx->sectionName($viewRecord->section_id) }}</b>
                    · {{ __('p5.roll') }} <b>{{ $viewRecord->roll_no ?? '—' }}</b>
                @else
                    · {{ __('p5.not_enrolled_year') }}
                @endif
            </div>
            <a class="btn btn-sm no-print" href="{{ route('academic.students.show', ['student' => $student, 'tab' => $tab]) }}"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>{{ __('p5.back_to_current') }}</a>
        </div>
    @elseif($ctx->isAllYears())
        <div class="sp-banner" role="status">
            <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
            <div class="grow"><strong>{{ __('p5.viewing_all') }}</strong></div>
            <a class="btn btn-sm no-print" href="{{ route('academic.students.show', ['student' => $student, 'tab' => $tab]) }}"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>{{ __('p5.back_to_current') }}</a>
        </div>
    @endif

    @if($ctx->allUnsupported)
        <p class="sp-note no-print"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p5.all_not_here') }}</p>
    @endif

    <div class="sp-viewing no-print">
        <form method="GET" action="{{ route('academic.students.show', $student) }}" class="sp-switch" data-auto-submit>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="sp-year-select" style="margin:0;font-weight:600">{{ __('p5.academic_year') }}</label>
            <x-form.select id="sp-year-select" name="year" :options="$yearOptions" :value="$ctx->isAllYears() ? 'all' : $ctx->yearId" :blank="false" />
            <noscript><button class="btn btn-sm" type="submit">{{ __('p5.show') }}</button></noscript>
        </form>
        <span class="ui-cell-sub">{{ __('p5.year_picker_note') }}</span>
    </div>
@endif
