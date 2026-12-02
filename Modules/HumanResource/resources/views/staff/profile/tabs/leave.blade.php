@php
    $scopeLabel = $ctx->isAllYears() ? __('p11.all_years') : ($ctx->year()?->title ?? '—');
@endphp

<div class="stat-grid tp-kpis">
    <div class="stat tp-kpi is-success"><div class="n">{{ $d['totals']['approved'] }}</div><div class="l"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>{{ __('p11.leave_approved_days') }}</div><div class="s">{{ $scopeLabel }}</div></div>
    <div class="stat tp-kpi {{ $d['totals']['pending'] > 0 ? 'is-warning' : '' }}"><div class="n">{{ $d['totals']['pending'] }}</div><div class="l"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>{{ __('p11.leave_pending_days') }}</div></div>
    <div class="stat tp-kpi"><div class="n">{{ $d['totals']['rejected'] }}</div><div class="l"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>{{ __('p11.leave_rejected_days') }}</div></div>
</div>

<x-ui.table :title="__('p11.leave_balances').' · '.$scopeLabel" :per-page="false" :empty="__('p11.leave_no_types')">
    <x-slot:head>
        <th>{{ __('a2.type') }}</th>
        <th class="col-num">{{ __('p11.leave_allowed') }}</th><th class="col-num">{{ __('p11.leave_used') }}</th>
        <th class="col-num">{{ __('p11.leave_pending') }}</th><th class="col-num">{{ __('p11.leave_remaining') }}</th>
    </x-slot:head>
    @foreach($d['balances'] as $b)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $b['name'] }}</div></td>
            <td class="col-num">{{ $b['allowed'] ?? '—' }}</td>
            <td class="col-num">{{ $b['used'] }}</td>
            <td class="col-num">{{ $b['pending'] }}</td>
            <td class="col-num">@if($b['remaining'] === null)—@else<b class="{{ $b['remaining'] === 0 ? 'col-due' : '' }}">{{ $b['remaining'] }}</b>@endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$d['list']" :title="__('ui.leave_applications').' · '.$scopeLabel" :per-page="false" :empty="__('p11.leave_none')">
    <x-slot:head>
        <th>{{ __('a2.type') }}</th><th>{{ __('ui.from_to') }}</th><th class="col-num">{{ __('ui.days') }}</th>
        <th>{{ __('ui.status') }}</th><th>{{ __('ui.reason') }}</th>
    </x-slot:head>
    @foreach($d['list'] as $l)
        <x-ui.tr :loop="$loop">
            <td>{{ $d['typeNames'][$l->leave_type_id] ?? '—' }}</td>
            <td>{{ optional($l->from_date)->format('d M Y') }} — {{ optional($l->to_date)->format('d M Y') }}</td>
            <td class="col-num">{{ $l->days }}</td>
            <td>
                <x-ui.badge :status="$l->status" />
                @if($l->status === 'rejected' && $l->review_note)<div class="ui-cell-sub">{{ $l->review_note }}</div>@endif
            </td>
            <td>{{ $l->reason ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
