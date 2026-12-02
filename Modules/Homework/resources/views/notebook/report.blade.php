@extends('layouts.admin')
@section('title', __('p7.title_report'))

@section('content')
<x-ui.page-head :title="__('p7.title_report')" :subtitle="$scoped ? __('p7.report_sub_own', ['days' => $days]) : __('p7.report_sub', ['days' => $days])" :back="route('homework.notebook.index')">
    @include('partials.export-menu', ['route' => 'homework.notebook.report.export', 'params' => $exportParams])
    <a class="btn btn-ghost" href="{{ route('homework.notebook.report.print', $exportParams) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a>
</x-ui.page-head>

<style>
    tr.nb-gap-never td{background:rgba(220,38,38,.09)}
    tr.nb-gap-stale td{background:rgba(245,158,11,.11)}
    .nb-targets{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:.15rem;font-size:.85rem}
    .nb-targets li{overflow-wrap:anywhere}
</style>

{{-- What to look at: a filter (GET), not a record form. --}}
<x-form method="GET" :action="route('homework.notebook.report')" :submit="__('ui.load')" data-auto-submit>
    <input type="hidden" name="view" value="{{ $tab }}">
    <x-form.input type="number" name="days" :label="__('p7.gap_days')" :value="$days" min="1" max="365" step="1" col="2" />
    <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" :value="$filters['class_id']" :placeholder="__('a5.all_classes')" col="3" />
    @unless($scoped)
        <x-form.select name="staff_id" :label="__('ui.teacher')" :options="$teachers" :value="$filters['staff_id']" :placeholder="__('p7.all_teachers')" col="4" />
    @endunless
    <x-form.input type="date" name="from" :label="__('ui.from')" :value="$filters['from']" col="3" />
    <x-form.input type="date" name="to" :label="__('ui.to')" :value="$filters['to']" col="3" />
    <x-form.checkbox name="only_gaps" :label="__('p7.only_gaps')" :checked="$onlyGaps" :unchecked="null" value="1" col="4" />
</x-form>

@php($sum = $coverage['summary'])
@php($ago = fn ($n) => $n <= 0 ? __('p7.today') : __('p7.days_ago', ['n' => $n]))
<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('p7.total_checks') }}</dt><dd>{{ number_format($sum['checks']) }}</dd></div>
        <div><dt>{{ __('p7.teachers_active') }}</dt><dd>{{ number_format($sum['teachers']) }}</dd></div>
        <div><dt>{{ __('p7.tracked') }}</dt><dd>{{ number_format($sum['tracked']) }}</dd></div>
        <div><dt>{{ __('p7.never_checked') }}</dt><dd><x-ui.badge :tone="$sum['never'] > 0 ? 'danger' : 'success'">{{ number_format($sum['never']) }}</x-ui.badge></dd></div>
        <div><dt>{{ __('p7.not_in_days', ['days' => $days]) }}</dt><dd><x-ui.badge :tone="$sum['stale'] > 0 ? 'warning' : 'success'">{{ number_format($sum['stale']) }}</x-ui.badge></dd></div>
    </dl>
</div>

<div class="ui-tabs" role="tablist" style="margin:.2rem 0 .8rem">
    <a class="ui-tab {{ $tab === 'gaps' ? 'is-on' : '' }}" role="tab" href="{{ request()->fullUrlWithQuery(['view' => 'gaps', 'page' => null]) }}"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>{{ __('p7.tab_gaps') }}</a>
    <a class="ui-tab {{ $tab === 'teachers' ? 'is-on' : '' }}" role="tab" href="{{ request()->fullUrlWithQuery(['view' => 'teachers', 'page' => null]) }}"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ __('p7.tab_teachers') }}</a>
</div>

@if($tab === 'teachers')
    <x-ui.table :paginator="$rows" :title="__('p7.report_by_teacher')" :empty="__('p7.no_checks_in_range')">
        <x-slot:head>
            <th>{{ __('ui.teacher') }}</th>
            <th class="col-num">{{ __('p7.checks') }}</th>
            <th class="col-num">{{ __('p7.students_checked') }}</th>
            <th>{{ __('p7.what_checked') }}</th>
            <th>{{ __('p7.last_checked') }}</th>
        </x-slot:head>
        @foreach($rows as $t)
            <x-ui.tr :loop="$loop" :id="$loop->index" :trashed="false">
                <td><div class="ui-cell-title">{{ $t['name'] }}</div><div class="ui-cell-sub">{{ __('p7.classes_covered') }}: {{ $t['class_count'] }}</div></td>
                <td class="col-num">{{ number_format($t['checks']) }}</td>
                <td class="col-num">{{ number_format($t['students_checked']) }}</td>
                <td>
                    <ul class="nb-targets">
                        @foreach(array_slice($t['targets'], 0, 4) as $target)<li>{{ $target }}</li>@endforeach
                        @if(count($t['targets']) > 4)<li class="ui-cell-sub">{{ __('p7.and_more', ['n' => count($t['targets']) - 4]) }}</li>@endif
                    </ul>
                </td>
                <td>
                    @if($t['last_check_date'])
                        <div class="ui-cell-title">{{ \Illuminate\Support\Carbon::parse($t['last_check_date'])->format('d M Y') }}</div>
                        <div class="ui-cell-sub">{{ $ago($t['days_since']) }}</div>
                    @else —@endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@else
    <x-ui.table :paginator="$rows" :title="__('p7.report_gaps', ['days' => $days])" :empty="$onlyGaps ? __('p7.no_gaps') : __('p7.no_tracked')">
        <x-slot:head>
            <th>{{ __('a5.class_section') }}</th>
            <th>{{ __('ui.subject') }}</th>
            <th>{{ __('ui.teacher') }}</th>
            <th class="col-num">{{ __('p7.checks') }}</th>
            <th>{{ __('p7.last_checked') }}</th>
            <th>{{ __('ui.status') }}</th>
        </x-slot:head>
        @foreach($rows as $g)
            <x-ui.tr :loop="$loop" :id="$loop->index" :trashed="false" class="nb-gap-{{ $g['status'] }}">
                <td><div class="ui-cell-title">{{ $g['class'] }} · {{ $g['section'] }}</div></td>
                <td>{{ $g['subject'] }}</td>
                <td>{{ $g['teachers'] ? implode(', ', $g['teachers']) : '—' }}</td>
                <td class="col-num">{{ number_format($g['checks']) }}</td>
                <td>
                    @if($g['last_check_date'])
                        <div class="ui-cell-title">{{ \Illuminate\Support\Carbon::parse($g['last_check_date'])->format('d M Y') }}</div>
                        <div class="ui-cell-sub">{{ $ago($g['days_since']) }}</div>
                    @else —@endif
                </td>
                <td>
                    @if($g['status'] === 'never')<x-ui.badge tone="danger">{{ __('p7.gap_never') }}</x-ui.badge>
                    @elseif($g['status'] === 'stale')<x-ui.badge tone="warning">{{ __('p7.gap_stale', ['days' => $days]) }}</x-ui.badge>
                    @else<x-ui.badge tone="success">{{ __('p7.gap_ok') }}</x-ui.badge>@endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
@endsection
