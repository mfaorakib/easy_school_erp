@php
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $by = $d['byStatus'];
    $tone = ['approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger'];
@endphp
<div class="card">
    <h3 class="sp-sec-title">{{ __('p5.leave') }} — {{ $scopeTitle }}</h3>
    <div class="stat-grid">
        @foreach(['approved', 'pending', 'rejected'] as $st)
            <div class="stat"><div class="n">{{ (int) ($by[$st]->n ?? 0) }}</div><div class="l">{{ __('p5.leave_'.$st) }}@if(($by[$st]->days ?? 0) > 0) · {{ rtrim(rtrim(number_format((float) $by[$st]->days, 1), '0'), '.') }} {{ __('p5.days') }}@endif</div></div>
        @endforeach
    </div>
</div>

<x-ui.table :paginator="$d['rows']" :title="__('p5.leave_history')" :per-page="false" :empty="__('p5.no_leave')">
    <x-slot:head>
        <th>{{ __('p5.leave_type') }}</th><th>{{ __('p5.from') }}</th><th>{{ __('p5.to') }}</th><th class="col-num">{{ __('p5.days') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('p5.reason') }}</th>
    </x-slot:head>
    @foreach($d['rows'] as $l)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $d['typeNames'][$l->leave_type_id] ?? '—' }}</div>@if($ctx->isAllYears())<div class="ui-cell-sub">{{ $ctx->yearTitle((int) $l->academic_year_id) }}</div>@endif</td>
            <td>{{ $l->from_date?->format('d M Y') }}</td>
            <td>{{ $l->to_date?->format('d M Y') }}</td>
            <td class="col-num">{{ rtrim(rtrim(number_format((float) $l->days, 1), '0'), '.') }}</td>
            <td><x-ui.badge :tone="$tone[$l->status] ?? 'muted'" :label="__('p5.leave_'.$l->status)" /></td>
            <td>{{ $l->reason ?: '—' }}@if($l->review_note)<div class="ui-cell-sub">{{ $l->review_note }}</div>@endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
