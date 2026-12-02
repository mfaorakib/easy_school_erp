@php
    $scopeLabel = $ctx->isAllYears() ? __('p11.all_years') : ($ctx->year()?->title ?? '—');
    $avg = $d['average'];
@endphp

<div class="stat-grid tp-kpis">
    <div class="stat tp-kpi is-info"><div class="n">{{ $d['count'] }}</div><div class="l"><i class="fa-solid fa-star-half-stroke" aria-hidden="true"></i>{{ __('p11.ev_count') }}</div><div class="s">{{ $scopeLabel }}</div></div>
    <div class="stat tp-kpi {{ $avg === null ? '' : ($avg >= 7 ? 'is-success' : ($avg >= 5 ? 'is-warning' : 'is-danger')) }}"><div class="n">{{ $avg ?? '—' }}</div><div class="l"><i class="fa-solid fa-chart-line" aria-hidden="true"></i>{{ __('p11.ev_average') }}</div></div>
    <div class="stat tp-kpi"><div class="n">{{ $d['last']?->format('d M Y') ?? '—' }}</div><div class="l"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>{{ __('p11.ev_last') }}</div></div>
</div>

<x-ui.table :paginator="$d['list']" :title="__('p11.tab_evaluations').' · '.$scopeLabel" :per-page="false" :empty="__('p11.ev_none')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p11.ev_term') }}</th><th>{{ __('p11.ev_criteria') }}</th>
        <th class="col-num">{{ __('p11.ev_score') }}</th><th>{{ __('p11.ev_by') }}</th><th>{{ __('p11.ev_remarks') }}</th>
    </x-slot:head>
    @foreach($d['list'] as $e)
        <x-ui.tr :loop="$loop">
            <td>{{ $e->evaluation_date?->format('d M Y') }}</td>
            <td>{{ $e->term ?: '—' }}</td>
            <td>
                @if(! empty($e->criteria))
                    <div class="tp-chips">@foreach($e->criteria as $c)<span class="tp-chip">{{ $c['name'] ?? '' }}: <b>{{ $c['score'] ?? '' }}</b></span>@endforeach</div>
                @else — @endif
            </td>
            <td class="col-num"><b>{{ number_format((float) $e->total_score, 2) }}</b></td>
            <td>{{ $e->evaluator?->name ?? '—' }}</td>
            <td>{{ $e->remarks ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
