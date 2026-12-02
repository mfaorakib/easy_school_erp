@php
    $s = $d['summary'];
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $pts = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
@endphp

<div class="card">
    <h3 class="sp-sec-title">{{ __('p5.behaviour') }} — {{ $scopeTitle }}</h3>
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ (int) $s->n }}</div><div class="l">{{ __('p5.beh_records') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $s->good }}</div><div class="l">{{ __('p5.beh_good') }}</div></div>
        <div class="stat"><div class="n {{ (int) $s->bad > 0 ? 'col-due' : '' }}">{{ (int) $s->bad }}</div><div class="l">{{ __('p5.beh_bad') }}</div></div>
        <div class="stat"><div class="n">{{ $pts($s->points) }}</div><div class="l">{{ __('p5.beh_points') }}</div></div>
    </div>
</div>

<x-ui.table :paginator="$d['records']" :title="__('p5.beh_log')" :per-page="false" :empty="__('p5.no_behaviour')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p5.beh_type') }}</th><th class="col-num">{{ __('p5.beh_points') }}</th><th>{{ __('p5.comment') }}</th><th>{{ __('p5.recorded_by') }}</th>
    </x-slot:head>
    @foreach($d['records'] as $r)
        <x-ui.tr :loop="$loop">
            <td>{{ $r->incident_date?->format('d M Y') }}@if($ctx->isAllYears())<div class="ui-cell-sub">{{ $ctx->yearTitle((int) $r->academic_year_id) }}</div>@endif</td>
            <td><div class="ui-cell-title">{{ $r->type?->title ?? '—' }}</div></td>
            <td class="col-num"><x-ui.badge :tone="(float) $r->points > 0 ? 'success' : ((float) $r->points < 0 ? 'danger' : 'muted')" :label="$pts($r->points)" /></td>
            <td>{{ $r->comment ?: '—' }}</td>
            <td>{{ $r->creator?->name ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
