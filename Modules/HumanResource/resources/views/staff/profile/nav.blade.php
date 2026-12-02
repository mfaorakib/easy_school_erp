@php
    $tabMeta = \Modules\HumanResource\Services\Profile\ProfileTabs::TABS;
    $carry = $ctx->carry();
    $yearScoped = \Modules\HumanResource\Services\Profile\ProfileTabs::usesYear($tab);
    $supportsAll = \Modules\HumanResource\Services\Profile\ProfileTabs::supportsAll($tab);

    $yearOptions = [];
    foreach ($ctx->years as $y) {
        $yearOptions[$y->id] = $y->title.($y->is_active ? ' ('.__('p11.running').')' : '');
    }
    if ($supportsAll) {
        $yearOptions = ['all' => __('p11.all_years')] + $yearOptions;
    }

    $viewYear = $ctx->year();
    $notCurrent = $yearScoped && ! $ctx->isAllYears() && ! $ctx->isActiveYear();
    $backUrl = route('hr.staff.show', ['staff' => $staff, 'tab' => $tab]);
@endphp

<nav class="tp-tabs no-print" role="tablist" aria-label="{{ __('p11.tabs') }}">
    @foreach($ctx->visibleTabs as $key)
        <a class="tp-tab {{ $key === $tab ? 'is-on' : '' }}" role="tab" aria-selected="{{ $key === $tab ? 'true' : 'false' }}"
           href="{{ route('hr.staff.show', ['staff' => $staff, 'tab' => $key] + $carry) }}">
            <i class="fa-solid {{ $tabMeta[$key]['icon'] }}" aria-hidden="true"></i>{{ __('p11.tab_'.$key) }}
        </a>
    @endforeach
</nav>

@if($yearScoped)
    @if($notCurrent && $viewYear)
        <div class="tp-banner" role="status">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            <div class="grow"><strong>{{ __('p11.viewing_past', ['year' => $viewYear->title]) }}</strong></div>
            <a class="btn btn-sm no-print" href="{{ $backUrl }}"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>{{ __('p11.back_to_current') }}</a>
        </div>
    @elseif($ctx->isAllYears())
        <div class="tp-banner" role="status">
            <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
            <div class="grow"><strong>{{ __('p11.viewing_all') }}</strong></div>
            <a class="btn btn-sm no-print" href="{{ $backUrl }}"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>{{ __('p11.back_to_current') }}</a>
        </div>
    @endif

    @if($ctx->allUnsupported)
        <p class="tp-note no-print"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p11.all_not_here') }}</p>
    @endif

    <div class="tp-viewing no-print">
        <form method="GET" action="{{ route('hr.staff.show', $staff) }}" class="tp-switch" data-auto-submit>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="tp-year-select" style="margin:0;font-weight:600">{{ __('p11.academic_year') }}</label>
            <x-form.select id="tp-year-select" name="year" :options="$yearOptions" :value="$ctx->isAllYears() ? 'all' : $ctx->yearId" :blank="false" />
            <noscript><button class="btn btn-sm" type="submit">{{ __('p11.show') }}</button></noscript>
        </form>
        <span class="ui-cell-sub">{{ __('p11.year_picker_note') }}</span>
    </div>
@endif
