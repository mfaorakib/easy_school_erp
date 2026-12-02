@extends('layouts.admin')
@section('title', __('ui.stipend_report'))

@section('content')
<x-ui.page-head :title="__('ui.stipend_report')">
    <a href="{{ route('fees.stipends.awards.index') }}" class="btn btn-ghost"><i class="fa-solid fa-award" aria-hidden="true"></i>{{ __('ui.stipend_awards') }}</a>
    {{-- Honest buttons: a real CSV (opens in Excel/Sheets) and a real PDF. --}}
    <a class="btn btn-ghost" href="{{ route('fees.stipends.report.export', array_merge(['format' => 'csv'], array_filter($filters))) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i>{{ __('a4.export_csv') }}</a>
    <a class="btn btn-ghost" href="{{ route('fees.stipends.report.export', array_merge(['format' => 'pdf'], array_filter($filters))) }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('a4.export_pdf') }}</a>
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.total') => number_format($total, 2),
    __('ui.students') => $students,
    __('ui.stipend_report') => $count,
]" />

<x-ui.table :paginator="$rows" :search="__('a4.stipend_search_ph')">
    <x-slot:filters>
        <x-form.select name="program_id" :options="$programs" :value="$filters['program_id']" :placeholder="__('ui.stipend_programs').': '.__('ui.all')" />
        <x-form.select name="source" :value="$filters['source']" :placeholder="__('ui.stipend_source').': '.__('ui.all')"
                       :options="collect($sources)->mapWithKeys(fn ($s) => [$s => __('ui.stipend_source_'.$s)])->all()" />
        <x-form.input type="date" name="from" :value="$filters['from']" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="$filters['to']" :aria-label="__('ui.to')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.stipend_programs') }}</th>
        <th>{{ __('ui.stipend_period') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a4.pay_method') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($rows as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td>{{ $d->paid_on?->format('d M Y') }}</td>
            <td><div class="ui-cell-title">{{ $d->award?->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $d->award?->student?->admission_no ?? '—' }}</div></td>
            <td>{{ $d->award?->program?->name ?? '—' }}<div class="ui-cell-sub">{{ $d->award?->program ? __('ui.stipend_source_'.$d->award->program->source) : '—' }}</div></td>
            <td>{{ $d->period ?? '—' }}</td>
            <td class="col-num"><strong>{{ number_format((float) $d->amount, 2) }}</strong></td>
            <td>{{ $d->method }}@if($d->reference)<div class="ui-cell-sub">{{ $d->reference }}</div>@endif</td>
            <td class="ui-actions-cell">
                @if($d->award)
                    <x-ui.row-actions :view="route('fees.stipends.awards.show', $d->award)" view-can="stipends.view" />
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
