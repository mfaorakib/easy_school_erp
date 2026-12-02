@extends('academiccore::print.layout', ['title' => __('p10.family_statement')])

@php
    $money = fn ($v) => $family['currency'].number_format((float) $v, 2);
    $totals = $family['totals'];
@endphp

@section('print-styles')
    .fam-child{margin:0 0 14px;page-break-inside:avoid}
    .fam-child h3{margin:0 0 4px;font-size:1rem}
    .fam-child .sub{font-size:.8rem;color:#64748b;margin-bottom:4px}
    .fam-total{margin-top:16px;border-top:2px solid #0f172a;padding-top:10px;display:flex;justify-content:flex-end;gap:1.6rem;font-size:1rem;flex-wrap:wrap}
    .fam-total .due{font-weight:800;color:#b91c1c}
    .fam-extra{margin-top:8px;font-size:.82rem;color:#475569;text-align:end}
    .sign{margin-top:34px;text-align:end}
    .sign span{display:inline-block;border-top:1.5px solid #475569;padding-top:5px;font-size:.82rem;color:#475569;min-width:170px;text-align:center}
@endsection

@section('subject')
    <div style="margin-top:6px;font-size:.9rem">
        @if($family['guardian']?->guardian_name)<b>{{ __('p10.guardian_label') }}:</b> {{ $family['guardian']->guardian_name }}@if($family['guardian']->guardian_mobile) · {{ $family['guardian']->guardian_mobile }}@endif<br>@endif
        <b>{{ __('p10.children') }}:</b> {{ collect($family['members'])->map(fn ($m) => $m['student']->full_name)->implode(', ') }}
    </div>
@endsection

@section('sheet')
    @foreach($family['members'] as $m)
        <div class="fam-child">
            <h3>{{ $m['student']->full_name }}
                @if($m['status'] !== 'active')<span class="pill info">{{ __('p10.status_'.$m['status']) }}</span>@endif
            </h3>
            <div class="sub">{{ __('a1.adm_no') }} {{ $m['student']->admission_no ?: '—' }} · {{ $m['class'] ?? '—' }}@if($m['section']) · {{ $m['section'] }}@endif · {{ __('ui.roll') }} {{ $m['roll'] ?? '—' }}</div>
            <table class="grid">
                <thead><tr><th>{{ __('a1.fee') }}</th><th class="num">{{ __('p10.billed') }}</th><th class="num">{{ __('p10.paid') }}</th><th class="num">{{ __('ui.due') }}</th></tr></thead>
                <tbody>
                @forelse($m['lines'] as $line)
                    @php $b = $line['balance']; @endphp
                    <tr>
                        <td>{{ $line['assignment']->master?->type?->name ?? $line['assignment']->master?->group?->name ?? __('p10.tl_fee') }}</td>
                        <td class="num">{{ $money($b['net']) }}</td>
                        <td class="num">{{ $money($b['settled']) }}</td>
                        <td class="num">{{ $money($b['due']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('p10.no_fees_assigned') }}</td></tr>
                @endforelse
                    <tr>
                        <td><b>{{ __('p10.child_subtotal') }}</b></td>
                        <td class="num"><b>{{ $money($m['billed']) }}</b></td>
                        <td class="num"><b>{{ $money($m['paid']) }}</b></td>
                        <td class="num"><b>{{ $money($m['due']) }}</b></td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="fam-total">
        <span>{{ __('p10.billed') }}: <b>{{ $money($totals['billed']) }}</b></span>
        <span>{{ __('p10.paid') }}: <b>{{ $money($totals['paid']) }}</b></span>
        <span class="due">{{ __('p10.family_due') }}: {{ $money($totals['due']) }}</span>
    </div>
    @if($totals['fines_pending'] > 0 || $totals['carried'] > 0)
        <div class="fam-extra">
            @if($totals['fines_pending'] > 0){{ __('p10.fines_pending') }}: {{ $money($totals['fines_pending']) }}@endif
            @if($totals['fines_pending'] > 0 && $totals['carried'] > 0) · @endif
            @if($totals['carried'] > 0){{ __('p10.carried') }}: {{ $money($totals['carried']) }}@endif
            — {{ __('p10.not_in_due') }}
        </div>
    @endif
    <div class="sign"><span>{{ __('p10.signature') }}</span></div>
@endsection
