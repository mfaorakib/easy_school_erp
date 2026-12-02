@php
    $contact = $staff->mobile ?: ($staff->user?->phone ?? null);
    $tabUrl = fn (string $key, array $extra = []) => route('hr.staff.show', ['staff' => $staff, 'tab' => $key] + $extra + $ctx->carry());
@endphp

<div class="card tp-hero">
    <div class="tp-hero-main">
        @if($photoUrl)
            <img class="tp-photo" src="{{ $photoUrl }}" alt="{{ $staff->displayName() }}">
        @else
            <span class="ui-avatar" style="width:84px;height:84px;font-size:1.9rem;flex-shrink:0" aria-hidden="true">{{ \App\Support\School::initial($staff->displayName()) }}</span>
        @endif
        <div class="tp-hero-info">
            <h2>{{ $staff->displayName() }}</h2>
            <ul class="tp-facts">
                <li><x-ui.badge :status="$staff->is_active ? 'active' : 'inactive'" :label="$staff->is_active ? __('ui.active') : __('ui.inactive')" /></li>
                @if($staff->leaving_date)
                    <li><x-ui.badge tone="warning" :label="__('a2.left_on', ['date' => $staff->leaving_date->format('d M Y')])" /></li>
                @endif
                <li><i class="fa-solid fa-hashtag" aria-hidden="true"></i>{{ __('a2.staff_no') }} <b>{{ $staff->staff_no ?: '—' }}</b></li>
                @if($staff->designation)
                    <li><i class="fa-solid fa-id-badge" aria-hidden="true"></i><b>{{ $staff->designation->title }}</b></li>
                @endif
                @if($staff->department)
                    <li><i class="fa-solid fa-building-user" aria-hidden="true"></i><b>{{ $staff->department->name }}</b></li>
                @endif
                @if($staff->user?->getRoleNames()->first())
                    <li><i class="fa-solid fa-user-tag" aria-hidden="true"></i>{{ $staff->user->getRoleNames()->first() }}</li>
                @endif
                @if($contact)
                    <li><i class="fa-solid fa-phone" aria-hidden="true"></i><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact) }}" dir="ltr">{{ $contact }}</a></li>
                @endif
                @if($staff->email)
                    <li><i class="fa-solid fa-envelope" aria-hidden="true"></i><a href="mailto:{{ $staff->email }}" dir="ltr">{{ $staff->email }}</a></li>
                @endif
            </ul>
        </div>
    </div>

    <div class="tp-actions no-print">
        @if($appointmentTemplateId)
            @can('documents.generate')
                <form method="POST" action="{{ route('documents.certificates.generate') }}" target="_blank">
                    @csrf
                    <input type="hidden" name="template_id" value="{{ $appointmentTemplateId }}">
                    <input type="hidden" name="holder_ids[]" value="{{ $staff->id }}">
                    <button class="btn btn-ghost" type="submit"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a2.print_appointment') }}</button>
                </form>
            @endcan
        @endif
        @if($ctx->can('earnings'))
            <a class="btn btn-ghost" href="{{ route('hr.staff.earnings.print', ['staff' => $staff] + ($ctx->from() ? ['from' => $ctx->from(), 'to' => $ctx->to()] : [])) }}" target="_blank"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>{{ __('p11.act_statement') }}</a>
        @endif
        <button type="button" class="btn btn-ghost" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p11.act_print_profile') }}</button>
    </div>
</div>

@if($kpis)
    <div class="stat-grid tp-kpis">
        @foreach($kpis as $k)
            @php($href = ($k['tab'] && $ctx->can($k['tab'])) ? $tabUrl($k['tab'], $k['extra']) : null)
            @if($href)<a href="{{ $href }}" class="stat tp-kpi is-{{ $k['tone'] }}">@else<div class="stat tp-kpi is-{{ $k['tone'] }}">@endif
                <div class="n">{{ $k['value'] }}</div>
                <div class="l"><i class="fa-solid {{ $k['icon'] }}" aria-hidden="true"></i>{{ $k['label'] }}</div>
                @if($k['sub'])<div class="s">{{ $k['sub'] }}</div>@endif
            @if($href)</a>@else</div>@endif
        @endforeach
    </div>
@endif
