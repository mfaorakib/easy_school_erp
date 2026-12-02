{{--
    Student profile > early-warning banner + flag chips (for the profile header).

        @include('academiccore::students.profile.partials.risk', ['student' => $student])

    Takes $student. Optional: $flags (already computed, e.g. from StudentRiskService::flagsFor),
    $showEmpty (true = say "no flags" instead of rendering nothing), $link (false = no link to the list).
    Money flags (fee due / overdue) are only computed for a viewer who has fees.view.
--}}
@php
    $flags = $flags ?? app(\Modules\AcademicCore\Services\StudentRiskService::class)
        ->flagsFor($student, (bool) auth()->user()?->can('fees.view'));
    $top = \Modules\AcademicCore\Services\StudentRiskService::topSeverity($flags);
    $showEmpty = $showEmpty ?? false;
    $link = ($link ?? true) && auth()->user()?->can('students.view');
    $icons = [
        'low_attendance' => 'fa-calendar-xmark', 'absent_streak' => 'fa-user-clock', 'late_arrivals' => 'fa-clock',
        'fee_due' => 'fa-money-bill-wave', 'fee_overdue' => 'fa-hourglass-end',
        'failed_subjects' => 'fa-file-circle-xmark', 'failed_result' => 'fa-file-circle-xmark',
        'low_behaviour' => 'fa-scale-unbalanced', 'follow_up' => 'fa-flag',
    ];
@endphp
@include('academiccore::students.profile.partials._p10-styles')

@if(count($flags) > 0)
    <div class="p10-banner is-{{ $top }}" role="status" id="risk-flags">
        <div class="p10-banner-title">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            {{ __('p10.risk_banner_'.$top) }}
            <span class="ui-cell-sub">{{ __('p10.risk_flag_count', ['count' => count($flags)]) }}</span>
            @if($link)<a href="{{ route('academic.risk.index') }}">{{ __('p10.all_at_risk') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>@endif
        </div>
        <ul class="p10-chips">
            @foreach($flags as $flag)
                <li><span class="p10-chip is-{{ $flag['severity'] }}" title="{{ __('p10.severity_'.$flag['severity']) }}">
                    <i class="fa-solid {{ $icons[$flag['code']] ?? 'fa-circle-exclamation' }}" aria-hidden="true"></i>{{ $flag['label'] }}
                </span></li>
            @endforeach
        </ul>
        <ul class="p10-flag-list">
            @foreach($flags as $flag)
                <li><b>{{ $flag['label'] }}:</b> <span>{{ $flag['detail'] }}</span></li>
            @endforeach
        </ul>
    </div>
@elseif($showEmpty)
    <div class="p10-ok" id="risk-flags"><i class="fa-solid fa-circle-check" aria-hidden="true" style="color:var(--success)"></i> {{ __('p10.no_flags') }}</div>
@endif
