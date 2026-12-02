@php
    $cases = $d['statuses'];
    $label = fn ($code) => \Modules\Attendance\Enums\AttendanceStatus::tryFrom($code)?->label() ?? $code;
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
    $scopeLabel = $ctx->isAllYears() ? __('p11.all_years') : ($ctx->year()?->title ?? '—');
    $tone = fn ($v) => $v === null ? 'muted' : ($v >= 85 ? 'success' : ($v >= 70 ? 'warning' : 'danger'));
@endphp

<div class="stat-grid tp-kpis">
    <div class="stat tp-kpi is-{{ $tone($d['scopePercent']) }}"><div class="n">{{ $pct($d['scopePercent']) }}</div><div class="l"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>{{ __('p11.att_selected') }}</div><div class="s">{{ $scopeLabel }}</div></div>
    <div class="stat tp-kpi is-{{ $tone($d['allPercent']) }}"><div class="n">{{ $pct($d['allPercent']) }}</div><div class="l"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i>{{ __('p11.att_all') }}</div><div class="s">{{ __('p11.att_days', ['n' => array_sum($d['all'])]) }}</div></div>
    @foreach($cases as $case)
        <div class="stat tp-kpi"><div class="n">{{ $d['scope'][$case->value] ?? 0 }}</div><div class="l">{{ $case->label() }}</div></div>
    @endforeach
</div>

<div class="tp-split">
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> {{ __('p11.att_per_year') }}</h3>
        @if($d['perYear']->isEmpty())
            <x-ui.empty :text="__('p11.att_none')" icon="fa-calendar-check" />
        @else
            <ul class="tp-list">
                @foreach($ctx->years as $y)
                    @continue(! $d['perYear']->has($y->id))
                    @php($counts = $d['perYear'][$y->id])
                    <li>
                        <span><b>{{ $y->title }}</b><div class="sub">{{ __('p11.att_days', ['n' => array_sum($counts)]) }}</div></span>
                        <b>{{ $pct(\Modules\HumanResource\Services\Profile\OtherTabs::percent($counts)) }}</b>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> {{ __('p11.att_per_month') }} · {{ $scopeLabel }}</h3>
        @if(! $d['months'])
            <x-ui.empty :text="__('p11.att_none')" icon="fa-calendar-check" />
        @else
            <div class="ui-table-wrap">
                <table class="no-stack">
                    <thead><tr><th>{{ __('p11.month') }}</th>@foreach($cases as $case)<th class="col-num" title="{{ $case->label() }}">{{ $case->value }}</th>@endforeach<th class="col-num">%</th></tr></thead>
                    <tbody>
                    @foreach($d['months'] as $ym => $counts)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $ym)->translatedFormat('M Y') }}</td>
                            @foreach($cases as $case)<td class="col-num">{{ $counts[$case->value] ?? 0 }}</td>@endforeach
                            <td class="col-num"><b>{{ $pct(\Modules\HumanResource\Services\Profile\OtherTabs::percent($counts)) }}</b></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="tp-note">{{ collect($cases)->map(fn ($c) => $c->value.' = '.$c->label())->implode(' · ') }}</p>
        @endif
    </div>
</div>

<x-ui.table :paginator="$d['list']" :title="__('p11.att_log').' · '.$scopeLabel" :per-page="false" :empty="__('p11.att_none')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('a2.note') }}</th>
    </x-slot:head>
    @foreach($d['list'] as $a)
        <x-ui.tr :loop="$loop">
            <td>{{ $a->date?->format('d M Y') }}<div class="ui-cell-sub">{{ __('p6.day_'.strtolower($a->date?->englishDayOfWeek ?? 'friday')) }}</div></td>
            <td><x-ui.badge :status="$a->status?->value === 'P' ? 'present' : ($a->status?->value === 'A' ? 'absent' : ($a->status?->value === 'H' ? 'info' : 'late'))" :label="$a->status?->label() ?? '—'" /></td>
            <td>{{ $a->note ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
