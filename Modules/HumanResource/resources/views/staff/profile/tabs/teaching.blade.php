@php
    $has = fn ($k) => $d[$k] !== null;
    $jumps = collect(['proxy', 'notebooks', 'homework', 'lessons'])->filter($has);
    $activeYearId = $ctx->activeYear?->id;
@endphp

@if($jumps->count() > 1)
    <div class="tp-jump no-print">
        @foreach($jumps as $k)<a href="#tp-{{ $k }}">{{ __('p11.sec_'.$k) }}</a>@endforeach
    </div>
@endif

@if($jumps->isEmpty())
    <div class="card"><x-ui.empty :text="__('p11.nothing_to_show')" icon="fa-clipboard-list" /></div>
@endif

{{-- ===================== proxy classes ===================== --}}
@if($has('proxy'))
@php($px = $d['proxy'])
<div id="tp-proxy" class="tp-anchor">
    <div class="stat-grid tp-kpis">
        <div class="stat tp-kpi is-info"><div class="n">{{ $px['totals']['given'] }}</div><div class="l"><i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>{{ __('p11.proxy_given') }}</div><div class="s">{{ __('p11.proxy_given_sub', ['n' => $px['totals']['taken']]) }}</div></div>
        <div class="stat tp-kpi is-warning"><div class="n">{{ $px['totals']['received'] }}</div><div class="l"><i class="fa-solid fa-person-walking-arrow-loop-left" aria-hidden="true"></i>{{ __('p11.proxy_received') }}</div><div class="s">{{ __('p11.proxy_received_sub') }}</div></div>
    </div>

    @if($px['months']->isNotEmpty())
        <x-ui.table :title="__('p11.proxy_by_month')" :per-page="false">
            <x-slot:head>
                <th>{{ __('p11.month') }}</th><th class="col-num">{{ __('p11.proxy_given') }}</th><th class="col-num">{{ __('p11.proxy_received') }}</th>
            </x-slot:head>
            @foreach($px['months'] as $m)
                <x-ui.tr :loop="$loop">
                    <td><div class="ui-cell-title">{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m['month'])->translatedFormat('F Y') }}</div></td>
                    <td class="col-num">{{ $m['given'] }}</td>
                    <td class="col-num">{{ $m['received'] }}</td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
    @endif

    <x-ui.table :paginator="$px['list']" :title="__('p11.proxy_log')" :per-page="false" :empty="__('p11.no_proxy')">
        <x-slot:toolbar>
            <div class="ui-tabs no-print" role="tablist">
                @foreach(['all' => __('ui.all'), 'given' => __('p11.proxy_given_short'), 'received' => __('p11.proxy_received_short')] as $key => $label)
                    <a class="ui-tab {{ $px['role'] === $key ? 'is-on' : '' }}" role="tab" href="{{ request()->fullUrlWithQuery(['proxy' => $key === 'all' ? null : $key, 'px' => null]) }}">{{ $label }}</a>
                @endforeach
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <th>{{ __('ui.date') }}</th><th>{{ __('p11.class') }}</th><th>{{ __('p11.period') }} · {{ __('p11.subject') }}</th>
            <th>{{ __('p11.direction') }}</th><th>{{ __('p11.who') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('ui.reason') }}</th>
        </x-slot:head>
        @foreach($px['list'] as $r)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $r['date']?->format('d M Y') }}</div><div class="ui-cell-sub">{{ __('p6.day_'.strtolower($r['date']?->englishDayOfWeek ?? 'friday')) }}</div></td>
                <td>{{ $r['class'] }} · {{ $r['section'] }}</td>
                <td>{{ $r['period'] }}<div class="ui-cell-sub">{{ $r['subject'] }}</div></td>
                <td>
                    @if($r['role'] === 'given')<x-ui.badge tone="info" :label="__('p11.proxy_given_short')" />@else<x-ui.badge tone="warning" :label="__('p11.proxy_received_short')" />@endif
                </td>
                <td>{{ $r['other'] }}<div class="ui-cell-sub">{{ $r['role'] === 'given' ? __('p11.covered_for') : __('p11.covered_by_short') }}</div></td>
                <td><x-ui.badge :tone="['assigned' => 'info', 'taken' => 'success', 'cancelled' => 'danger'][$r['status']] ?? 'muted'" :label="__('p6.status_'.$r['status'])" /></td>
                <td>{{ $r['reason'] ? __('p6.reason_'.$r['reason']) : '—' }}@if($r['notes'])<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($r['notes'], 60) }}</div>@endif</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
    @can('timetable.view')
        <p class="tp-note no-print"><a href="{{ route('timetable.proxy.index') }}">{{ __('p11.open_proxy_log') }}</a></p>
    @endcan
</div>
@endif

{{-- ===================== notebook checks ===================== --}}
@if($has('notebooks'))
@php($nb = $d['notebooks'])
@php($ns = $nb['summary'])
<div id="tp-notebooks" class="tp-anchor" style="margin-top:1rem">
    <div class="stat-grid tp-kpis">
        <div class="stat tp-kpi is-info"><div class="n">{{ $ns['total'] }}</div><div class="l"><i class="fa-solid fa-book-open" aria-hidden="true"></i>{{ __('p11.nb_checks') }}</div><div class="s">{{ __('p11.nb_classes', ['classes' => $ns['classes'], 'sections' => $ns['class_sections']]) }}</div></div>
        <div class="stat tp-kpi"><div class="n">{{ number_format($ns['students_checked']) }}</div><div class="l"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ __('p11.nb_students') }}</div></div>
        <div class="stat tp-kpi"><div class="n">{{ $ns['last_check_date'] ? \Illuminate\Support\Carbon::parse($ns['last_check_date'])->format('d M Y') : '—' }}</div><div class="l"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>{{ __('p11.nb_last') }}</div></div>
    </div>

    <x-ui.table :title="__('p11.nb_per_subject')" :per-page="false" :empty="__('p11.no_notebooks')">
        <x-slot:head>
            <th>{{ __('p11.class') }}</th><th>{{ __('p11.subject') }}</th>
            <th class="col-num">{{ __('p11.nb_checks') }}</th><th class="col-num">{{ __('p11.nb_students') }}</th><th>{{ __('p11.nb_last') }}</th>
        </x-slot:head>
        @foreach($nb['perSubject'] as $r)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $r['class'] }}</div><div class="ui-cell-sub">{{ $r['section'] }}</div></td>
                <td>{{ $r['subject'] }}</td>
                <td class="col-num">{{ $r['checks'] }}</td>
                <td class="col-num">{{ number_format($r['students']) }}</td>
                <td>{{ $r['last']?->format('d M Y') ?? '—' }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>

    @if($nb['recent']->isNotEmpty())
        <x-ui.table :title="__('p11.nb_recent')" :per-page="false">
            <x-slot:head>
                <th>{{ __('ui.date') }}</th><th>{{ __('p11.class') }}</th><th>{{ __('p11.subject') }}</th><th>{{ __('p11.kind') }}</th>
                <th class="col-num">{{ __('p11.nb_students') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
            </x-slot:head>
            @foreach($nb['recent'] as $r)
                @php($c = $r['check'])
                <x-ui.tr :loop="$loop">
                    <td>{{ $c->check_date?->format('d M Y') }}</td>
                    <td>{{ $r['class'] }} · {{ $r['section'] }}</td>
                    <td>{{ $r['subject'] }}</td>
                    <td>{{ $c->kindLabel() }}</td>
                    <td class="col-num">{{ $c->checked_count }} / {{ $c->total_students }}</td>
                    <td class="ui-actions-cell">
                        @if($r['linkable'] && Route::has('homework.notebook.show'))
                            <x-ui.row-actions :view="route('homework.notebook.show', $c)" view-can="homework.view" />
                        @endif
                    </td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
    @endif
</div>
@endif

{{-- ===================== homework ===================== --}}
@if($has('homework'))
@php($hw = $d['homework'])
<div id="tp-homework" class="tp-anchor" style="margin-top:1rem">
    <div class="stat-grid tp-kpis">
        <div class="stat tp-kpi is-info"><div class="n">{{ $hw['assigned'] }}</div><div class="l"><i class="fa-solid fa-pen-ruler" aria-hidden="true"></i>{{ __('p11.hw_assigned') }}</div></div>
        <div class="stat tp-kpi is-success"><div class="n">{{ $hw['evaluated'] }}</div><div class="l"><i class="fa-solid fa-check-double" aria-hidden="true"></i>{{ __('p11.hw_evaluated') }}</div></div>
        <div class="stat tp-kpi {{ $hw['pending'] > 0 ? 'is-warning' : '' }}"><div class="n">{{ $hw['pending'] }}</div><div class="l"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>{{ __('p11.hw_pending') }}</div></div>
    </div>
    <x-ui.table :title="__('p11.hw_recent')" :per-page="false" :empty="__('p11.no_homework')">
        <x-slot:head>
            <th>{{ __('ui.date') }}</th><th>{{ __('p11.title') }}</th><th>{{ __('p11.class') }}</th><th>{{ __('p11.subject') }}</th>
            <th>{{ __('p11.due') }}</th><th class="col-num">{{ __('p11.hw_marked') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
        </x-slot:head>
        @foreach($hw['recent'] as $r)
            @php($h = $r['homework'])
            <x-ui.tr :loop="$loop">
                <td>{{ $h->homework_date?->format('d M Y') }}</td>
                <td><div class="ui-cell-title">{{ $h->title }}</div></td>
                <td>{{ $r['class'] }} · {{ $r['section'] }}</td>
                <td>{{ $r['subject'] }}</td>
                <td>{{ $h->submission_date?->format('d M Y') ?? '—' }}</td>
                <td class="col-num">{{ $h->complete_count }} / {{ $h->marked_count }}</td>
                <td class="ui-actions-cell">
                    @if($r['linkable'] && Route::has('homework.homeworks.show'))
                        <x-ui.row-actions :view="route('homework.homeworks.show', $h)" view-can="homework.view" />
                    @endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</div>
@endif

{{-- ===================== lesson plans ===================== --}}
@if($has('lessons'))
@php($ls = $d['lessons'])
<div id="tp-lessons" class="tp-anchor" style="margin-top:1rem">
    <div class="stat-grid tp-kpis">
        <div class="stat tp-kpi is-info"><div class="n">{{ $ls['lessons'] }}</div><div class="l"><i class="fa-solid fa-book" aria-hidden="true"></i>{{ __('p11.ls_lessons') }}</div></div>
        <div class="stat tp-kpi"><div class="n">{{ $ls['done'] }} / {{ $ls['topics'] }}</div><div class="l"><i class="fa-solid fa-list-check" aria-hidden="true"></i>{{ __('p11.ls_topics') }}</div></div>
        <div class="stat tp-kpi {{ $ls['progress'] >= 70 ? 'is-success' : ($ls['topics'] > 0 ? 'is-warning' : '') }}"><div class="n">{{ $ls['progress'] }}%</div><div class="l"><i class="fa-solid fa-bars-progress" aria-hidden="true"></i>{{ __('p11.ls_progress') }}</div></div>
    </div>
    <x-ui.table :title="__('p11.ls_recent')" :per-page="false" :empty="__('p11.no_lessons')">
        <x-slot:head>
            <th>{{ __('p11.title') }}</th><th>{{ __('p11.class') }}</th><th>{{ __('p11.subject') }}</th>
            <th class="col-num">{{ __('p11.ls_topics') }}</th><th>{{ __('p11.ls_progress') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
        </x-slot:head>
        @foreach($ls['recent'] as $r)
            @php($l = $r['lesson'])
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $l->title }}</div><div class="ui-cell-sub">{{ $l->lesson_date?->format('d M Y') }}</div></td>
                <td>{{ $r['class'] }} · {{ $r['section'] }}</td>
                <td>{{ $r['subject'] }}</td>
                <td class="col-num">{{ $l->completed_count }} / {{ $l->topics_count }}</td>
                <td><div class="tp-progress" title="{{ $r['progress'] }}%"><span style="width:{{ $r['progress'] }}%"></span></div> {{ $r['progress'] }}%</td>
                <td class="ui-actions-cell">
                    @if($r['linkable'] && Route::has('lesson.lessons.show'))
                        <x-ui.row-actions :view="route('lesson.lessons.show', $l)" view-can="lesson.view" />
                    @endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</div>
@endif
