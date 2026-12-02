<div class="card">
    <h3 class="tp-sec-title"><i class="fa-solid fa-id-card" aria-hidden="true"></i> {{ __('p11.personal_details') }}</h3>
    <dl class="ui-dl">
        <div><dt>{{ __('a2.role') }}</dt><dd>{{ $staff->user?->getRoleNames()->first() ?? '—' }}</dd></div>
        <div><dt>{{ __('a2.designation') }}</dt><dd>{{ optional($staff->designation)->title ?? '—' }}</dd></div>
        <div><dt>{{ __('a2.department') }}</dt><dd>{{ optional($staff->department)->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.mobile') }}</dt><dd dir="ltr">{{ $staff->mobile ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.email') }}</dt><dd dir="ltr">{{ $staff->email ?: '—' }}</dd></div>
        <div><dt>{{ __('a2.date_of_joining') }}</dt><dd>{{ optional($staff->date_of_joining)->format('d M Y') ?? '—' }}</dd></div>
        <div><dt>{{ __('a2.date_of_birth') }}</dt><dd>{{ optional($staff->date_of_birth)->format('d M Y') ?? '—' }}</dd></div>
        <div><dt>{{ __('a2.qualification') }}</dt><dd>{{ $staff->qualification ?: '—' }}</dd></div>
        <div class="is-wide"><dt>{{ __('ui.address') }}</dt><dd>{{ $staff->current_address ?: '—' }}</dd></div>
        @if($staff->permanent_address)
            <div class="is-wide"><dt>{{ __('p11.permanent_address') }}</dt><dd>{{ $staff->permanent_address }}</dd></div>
        @endif
        @if($staff->bank_name || $staff->bank_account_no || $staff->bank_branch)
            <div><dt>{{ __('ui.bank_name') }}</dt><dd>{{ $staff->bank_name ?: '—' }}</dd></div>
            <div><dt>{{ __('ui.bank_account_no') }}</dt><dd dir="ltr">{{ $staff->bank_account_no ?: '—' }}</dd></div>
            <div><dt>{{ __('ui.bank_branch') }}</dt><dd>{{ $staff->bank_branch ?: '—' }}</dd></div>
        @endif
    </dl>
</div>

@php
    // Doorways into the other tabs this viewer may open, so the overview is a map of the profile.
    $doors = collect($ctx->visibleTabs)->reject(fn ($k) => $k === 'overview');
@endphp
@if($doors->isNotEmpty())
    <div class="card no-print">
        <h3 class="tp-sec-title"><i class="fa-solid fa-compass" aria-hidden="true"></i> {{ __('p11.explore') }}</h3>
        <div class="tp-jump" style="margin:0">
            @foreach($doors as $key)
                <a href="{{ route('hr.staff.show', ['staff' => $staff, 'tab' => $key]) }}"><i class="fa-solid {{ \Modules\HumanResource\Services\Profile\ProfileTabs::TABS[$key]['icon'] }}" aria-hidden="true"></i> {{ __('p11.tab_'.$key) }}</a>
            @endforeach
        </div>
        @unless($ctx->teaching)
            <p class="tp-note">{{ __('p11.non_teaching_note') }}</p>
        @endunless
    </div>
@endif
