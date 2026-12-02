@php
    $codes = \Modules\AcademicCore\Services\StudentProfile\AttendanceTab::CODES;
    $label = fn ($code) => __('p5.att_'.$code);
    $tones = ['P' => 'success', 'L' => 'warning', 'A' => 'danger', 'F' => 'warning', 'H' => 'info'];
    $cal = $d['calendar'];
    $dows = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];
    $keep = fn (array $extra) => request()->fullUrlWithQuery($extra + ['att_page' => null, 'mpage' => null]);
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $pct = fn ($p) => $p === null ? '—' : $p.'%';
@endphp

{{-- (a) all-time totals, and the viewed session beside them --}}
<div class="sp-split">
    <div class="card">
        <h3 class="sp-sec-title">{{ __('p5.att_all_time') }} <span class="ui-cell-sub">· {{ __('p5.att_every_class') }}</span></h3>
        <div class="stat-grid">
            <div class="stat"><div class="n">{{ $pct($d['totalPercent']) }}</div><div class="l">{{ __('p5.att_percent') }}</div></div>
            @foreach($codes as $c)
                <div class="stat"><div class="n">{{ $d['totals'][$c] }}</div><div class="l">{{ $label($c) }}</div></div>
            @endforeach
        </div>
    </div>
    @if(! $ctx->isAllYears())
        <div class="card">
            <h3 class="sp-sec-title">{{ $scopeTitle }}</h3>
            <div class="stat-grid">
                <div class="stat"><div class="n">{{ $pct($d['selectedPercent']) }}</div><div class="l">{{ __('p5.att_percent') }}</div></div>
                @foreach($codes as $c)
                    <div class="stat"><div class="n">{{ $d['selected'][$c] }}</div><div class="l">{{ $label($c) }}</div></div>
                @endforeach
            </div>
        </div>
    @endif
</div>
<p class="sp-note" style="margin:-.25rem 0 1rem">{{ __('p5.att_formula') }}</p>

{{-- (b) one row per academic year and class --}}
<x-ui.table :title="__('p5.att_by_year')" :empty="__('p5.no_attendance')">
    <x-slot:head>
        <th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.class') }}</th><th>{{ __('p5.section') }}</th>
        @foreach($codes as $c)<th class="col-num">{{ $label($c) }}</th>@endforeach
        <th class="col-num">{{ __('p5.att_percent') }}</th>
    </x-slot:head>
    @foreach($d['perYear'] as $row)
        <x-ui.tr :loop="$loop" :class="$row['year_id'] === $ctx->yearId ? 'is-picked' : ''">
            <td><div class="ui-cell-title">{{ $row['year'] }}</div></td>
            <td>{{ $row['class'] }}</td>
            <td>{{ $row['section'] }}</td>
            @foreach($codes as $c)<td class="col-num">{{ $row['counts'][$c] }}</td>@endforeach
            <td class="col-num"><b>{{ $pct($row['percent']) }}</b></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- (c) month by month --}}
<x-ui.table :paginator="$d['months']" :title="__('p5.att_by_month').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_attendance')">
    <x-slot:head>
        <th>{{ __('p5.month') }}</th>
        @foreach($codes as $c)<th class="col-num">{{ $label($c) }}</th>@endforeach
        <th class="col-num">{{ __('p5.att_percent') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($d['months'] as $ym => $m)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $m['label'] }}</div></td>
            @foreach($codes as $c)<td class="col-num">{{ $m['counts'][$c] }}</td>@endforeach
            <td class="col-num"><b>{{ $pct($m['percent']) }}</b></td>
            <td class="ui-actions-cell"><a class="ui-act is-extra" href="{{ $keep(['cal' => $ym]) }}" title="{{ __('p5.att_show_calendar') }}"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span>{{ __('p5.att_show_calendar') }}</span></a></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- (d) calendar --}}
<div class="card">
    <div class="sp-cal-head">
        <a class="btn btn-sm btn-ghost" href="{{ $keep(['cal' => $cal['prev']]) }}" aria-label="{{ __('p5.prev_month') }}"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
        <h3>{{ __('p5.att_calendar') }} — {{ $cal['label'] }}</h3>
        <a class="btn btn-sm btn-ghost" href="{{ $keep(['cal' => $cal['next']]) }}" aria-label="{{ __('p5.next_month') }}"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    </div>
    <div class="sp-cal" role="grid">
        @foreach($dows as $dw)<div class="dow">{{ __('p5.dow_'.$dw) }}</div>@endforeach
        @foreach($cal['weeks'] as $week)
            @foreach($week as $cell)
                @if($cell === null)
                    <div class="sp-day is-blank"></div>
                @else
                    <div class="sp-day {{ $cell['status'] ? 'has-'.$cell['status'] : '' }} {{ $cell['holiday'] ? 'is-holiday' : '' }} {{ $cell['weekend'] && ! $cell['status'] ? 'is-weekend' : '' }} {{ $cell['future'] ? 'is-future' : '' }} {{ $cell['today'] ? 'is-today' : '' }}"
                         title="{{ $cell['date'] }}{{ $cell['status'] ? ' — '.$label($cell['status']) : '' }}{{ $cell['holiday_title'] ? ' — '.$cell['holiday_title'] : '' }}">
                        <span>{{ $cell['day'] }}</span>
                        @if($cell['status'])<span class="code st-{{ $cell['status'] }}">{{ $cell['status'] }}</span>@endif
                    </div>
                @endif
            @endforeach
        @endforeach
    </div>
    <div class="sp-legend">
        @foreach($codes as $c)<span><i class="sp-dot st-{{ $c }}"></i>{{ $label($c) }}</span>@endforeach
        <span><i class="sp-dot" style="background:repeating-linear-gradient(45deg,#cbd5e1,#cbd5e1 3px,#f1f5f9 3px,#f1f5f9 6px)"></i>{{ __('p5.att_holiday_shaded') }}</span>
        <span><i class="sp-dot" style="background:var(--surface-2);border:1px solid var(--border)"></i>{{ __('p5.att_weekend') }}</span>
    </div>
    @unless($cal['hasData'])<p class="sp-note">{{ __('p5.att_month_empty') }}</p>@endunless
</div>

{{-- (e) the day log --}}
<x-ui.table :paginator="$d['log']" :title="__('p5.att_day_log').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_attendance')">
    <x-slot:filters>
        <input type="hidden" name="tab" value="attendance">
        <input type="hidden" name="year" value="{{ $ctx->isAllYears() ? 'all' : $ctx->yearId }}">
        <input type="hidden" name="cal" value="{{ $cal['month'] }}">
        <x-form.select name="month" :options="$d['monthOptions']" :value="$d['logMonth']" :placeholder="__('p5.all_months')" />
        <x-form.select name="status" :options="collect($codes)->mapWithKeys(fn ($c) => [$c => $label($c)])->all()" :value="$d['logStatus']" :placeholder="__('p5.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p5.day') }}</th><th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.class') }}</th><th>{{ __('p5.section') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('ui.notes') }}</th>
    </x-slot:head>
    @foreach($d['log'] as $a)
        <x-ui.tr :loop="$loop">
            <td>{{ $a->date->format('d M Y') }}</td>
            <td>{{ __('p5.day_'.strtolower($a->date->englishDayOfWeek)) }}</td>
            <td>{{ $ctx->yearTitle((int) $a->academic_year_id) }}</td>
            <td>{{ $d['logClasses'][$a->class_id] ?? '—' }}</td>
            <td>{{ $d['logSections'][$a->section_id] ?? '—' }}</td>
            <td><x-ui.badge :tone="$tones[$a->status->value] ?? 'muted'" :label="$label($a->status->value)" /></td>
            <td>{{ $a->note ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- subject-wise rows, when the school records them --}}
@if($d['subjects']->isNotEmpty())
    <x-ui.table :title="__('p5.att_by_subject')">
        <x-slot:head>
            <th>{{ __('p5.subject') }}</th>
            @foreach($codes as $c)<th class="col-num">{{ $label($c) }}</th>@endforeach
            <th class="col-num">{{ __('p5.att_percent') }}</th>
        </x-slot:head>
        @foreach($d['subjects'] as $row)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $row['subject'] }}</div></td>
                @foreach($codes as $c)<td class="col-num">{{ $row['counts'][$c] }}</td>@endforeach
                <td class="col-num"><b>{{ $pct($row['percent']) }}</b></td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
