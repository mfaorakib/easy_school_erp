@extends('layouts.admin')
@section('title', __('ui.evaluations'))

@section('content')
<x-ui.page-head :title="$evaluation->activityLabel()" :subtitle="__('ui.evaluations')" :back="route('leave.evaluations.index')">
    @can('leave.evaluation.manage')
        <a href="{{ route('leave.evaluations.edit', $evaluation) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.staff') => optional($evaluation->staff)->displayName(),
    __('ui.term') => $evaluation->term,
    __('ui.date') => $evaluation->evaluation_date?->format('d M Y'),
    __('ui.total_score') => number_format($evaluation->total_score, 2),
    __('a2.evaluated_by') => optional($evaluation->evaluator)->name,
]">
    <div class="is-wide"><dt>{{ __('a2.remarks') }}</dt><dd>{{ $evaluation->remarks ?: '—' }}</dd></div>
</x-ui.detail>

<x-ui.table :title="__('ui.criteria')" :empty="__('ui.no_records')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.score') }}</th>
    </x-slot:head>
    @foreach($evaluation->criteria ?? [] as $c)
        <x-ui.tr :loop="$loop" :id="$loop->index" :trashed="false">
            <td>{{ $c['name'] ?? '—' }}</td>
            <td class="col-num">{{ $c['score'] ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
