@extends('layouts.admin')
@section('title', __('p6.proxy_report'))

@section('content')
<x-ui.page-head :title="__('p6.proxy_report')" :subtitle="$from->format('d M Y').' – '.$to->format('d M Y')">
    <a href="{{ route('timetable.proxy.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-ghost"><i class="fa-solid fa-list" aria-hidden="true"></i>{{ __('p6.proxy_log') }}</a>
    <a href="{{ route('timetable.proxy.report.print', $query) }}" target="_blank" data-turbo="false" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a>
    <a href="{{ route('timetable.proxy.report.export', ['format' => 'csv'] + $query) }}" class="btn btn-ghost"><i class="fa-solid fa-file-csv" aria-hidden="true"></i>{{ __('p6.export_csv') }}</a>
    <a href="{{ route('timetable.proxy.report.export', ['format' => 'pdf'] + $query) }}" target="_blank" data-turbo="false" class="btn btn-ghost"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p6.export_pdf') }}</a>
</x-ui.page-head>

<x-ui.detail :items="[
    __('p6.given') => $totals['given'],
    __('p6.taken') => $totals['taken'],
    __('p6.received') => $totals['received'],
]" />

{{-- Fairness: who is covering the most, and who has not covered at all. --}}
@if($hint['top'] || $hint['never'])
<div class="card pr-hint">
    <h2 style="margin:0 0 .5rem;font-size:1rem"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> {{ __('p6.fairness') }}</h2>
    <ul>
        @if($hint['top'])
            <li>{{ __('p6.hint_top', ['name' => $hint['top']['staff']->displayName(), 'n' => $hint['top']['given']]) }}
                @if($hint['ratio'] && $hint['ratio'] > 1.5) — {{ __('p6.hint_ratio', ['ratio' => $hint['ratio']]) }}@endif
            </li>
            <li>{{ __('p6.hint_average', ['n' => $hint['average']]) }}</li>
        @endif
        @if($hint['never'])
            <li>{{ __('p6.hint_never', ['n' => $hint['never']]) }}@if($hint['never_names']): {{ implode(', ', $hint['never_names']) }}@if($hint['never'] > count($hint['never_names'])) …@endif @endif</li>
        @endif
    </ul>
</div>
@endif

<x-ui.table :paginator="$rows">
    <x-slot:filters>
        <x-form.input type="date" name="from" :value="$from->toDateString()" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="$to->toDateString()" :aria-label="__('ui.to')" />
        <x-form.select name="all" :options="['1' => __('p6.show_all_teachers')]" :value="request('all')" :placeholder="__('p6.only_with_proxies')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.teacher') }}</th>
        <th class="col-num">{{ __('p6.given') }}</th>
        <th class="col-num">{{ __('p6.taken') }}</th>
        <th class="col-num">{{ __('p6.received') }}</th>
        <th class="col-num">{{ __('p6.net') }}</th>
        <th class="col-num">{{ __('p6.share') }}</th>
        <th>{{ __('p6.by_class') }}</th>
    </x-slot:head>

    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $r['staff']->displayName() }}</div>
                @if($hint['top'] && $hint['top']['staff']->id === $r['staff']->id)<x-ui.badge tone="warning">{{ __('p6.covers_most') }}</x-ui.badge>@endif
            </td>
            <td class="col-num"><strong>{{ $r['given'] }}</strong></td>
            <td class="col-num">{{ $r['taken'] }}</td>
            <td class="col-num">{{ $r['received'] }}</td>
            <td class="col-num">{{ $r['net'] > 0 ? '+' : '' }}{{ $r['net'] }}</td>
            <td class="col-num">{{ $r['share'] }}%</td>
            <td>
                @forelse($r['classes'] as $name => $c)
                    <div class="ui-cell-sub">{{ $name }}: {{ __('p6.class_split', ['given' => $c['given'], 'received' => $c['received']]) }}</div>
                @empty
                    —
                @endforelse
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<style>
    .pr-hint ul{ margin:0; padding-inline-start:1.2rem; display:grid; gap:.25rem; }
</style>
@endsection
