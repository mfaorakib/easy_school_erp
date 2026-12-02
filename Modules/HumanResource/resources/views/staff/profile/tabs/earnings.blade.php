@php
    $m = fn ($v) => number_format((float) $v, 2);
    $f = $d['figures'];
    $scopeLabel = $ctx->isAllYears() ? __('p11.all_years') : ($ctx->year()?->title ?? '—');
    $statementUrl = route('hr.staff.earnings.print', ['staff' => $staff] + ($ctx->from() ? ['from' => $ctx->from(), 'to' => $ctx->to()] : []));
    $payslipUrl = fn ($p) => route('hr.staff.payslips.show', ['staff' => $staff, 'payslip' => $p->id]);
    $extra = $d['extras'];
    $duty = $d['duty'];
    $adv = $d['advances'];
@endphp

<div class="tp-jump no-print">
    <a href="#tp-summary">{{ __('p11.sec_summary') }}</a>
    <a href="#tp-salary">{{ __('p11.sec_salary') }}</a>
    @if($extra)<a href="#tp-extra">{{ __('p11.sec_extra') }}</a>@endif
    @if($duty)<a href="#tp-duty">{{ __('p11.sec_duty') }}</a>@endif
    @if($adv)<a href="#tp-advances">{{ __('p11.sec_advances') }}</a>@endif
    <a href="{{ $statementUrl }}" target="_blank"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i> {{ __('p11.act_statement') }}</a>
</div>

{{-- ===================== (e) TOTAL RECEIVED ===================== --}}
<div id="tp-summary" class="tp-anchor">
    <div class="tp-money">
        <div class="tp-total">
            <div class="k"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> {{ __('p11.total_received') }} · {{ $scopeLabel }}</div>
            <div class="v">{{ $m($f['received']) }}</div>
            <div class="k">{{ __('p11.total_received_sub', ['salary' => $m($f['salary_paid']), 'extra' => $m($f['extra_paid'])]) }}</div>
        </div>
        <div>
            <div class="k">{{ __('p11.salary_paid') }}</div>
            <div class="v">{{ $m($f['salary_paid']) }}</div>
            <div class="k">{{ __('p11.salary_paid_sub', ['n' => $f['paid_count']]) }}</div>
        </div>
        <div>
            <div class="k">{{ __('p11.extra_paid') }}</div>
            <div class="v">{{ $m($f['extra_paid']) }}</div>
            <div class="k">{{ __('p11.extra_paid_sub', ['slip' => $m($f['extra_in_payslips']), 'own' => $m($f['extra_standalone'])]) }}</div>
        </div>
        <div class="tp-owed {{ $f['advance_outstanding'] > 0 ? '' : 'is-clear' }}">
            <div class="k"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> {{ __('p11.advance_outstanding') }}</div>
            <div class="v {{ $f['advance_outstanding'] > 0 ? 'col-due' : 'col-ok' }}">{{ $m($f['advance_outstanding']) }}</div>
            <div class="k">{{ $f['advance_outstanding'] > 0 ? __('p11.advance_outstanding_sub') : __('p11.advance_none_owed') }}</div>
        </div>
    </div>

    <div class="tp-split">
        <div class="card">
            <h3 class="tp-sec-title"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> {{ __('p11.how_total_adds_up') }}</h3>
            <table class="tp-recon">
                <tr><td>{{ __('p11.salary_paid') }}</td><td>{{ $m($f['salary_paid']) }}</td></tr>
                <tr><td>{{ __('p11.extra_in_payslips') }}</td><td>{{ $m($f['extra_in_payslips']) }}</td></tr>
                <tr><td>{{ __('p11.extra_standalone') }}</td><td>{{ $m($f['extra_standalone']) }}</td></tr>
                <tr class="is-total"><td>{{ __('p11.total_received') }}</td><td>{{ $m($f['received']) }}</td></tr>
                <tr class="sub"><td>{{ __('p11.less_advance_kept') }}</td><td>− {{ $m($f['recovered']) }}</td></tr>
                <tr class="sub"><td>{{ __('p11.cash_handed_over') }}</td><td>{{ $m($f['cash']) }}</td></tr>
            </table>
            <p class="tp-note">{{ __('p11.no_double_count') }}</p>
            @if($f['open_count'] > 0)
                <p class="tp-note"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> {{ __('p11.unpaid_payslips', ['n' => $f['open_count'], 'amount' => $m($f['open_net'])]) }}</p>
            @endif
        </div>
        <div class="card">
            <h3 class="tp-sec-title"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> {{ __('p11.received_over_time') }}</h3>
            <table class="tp-recon">
                <tr><td>{{ $scopeLabel }}</td><td>{{ $m($f['received']) }}</td></tr>
                <tr><td>{{ __('p11.year_to_date', ['year' => now()->format('Y')]) }}</td><td>{{ $m($d['ytd']) }}</td></tr>
                <tr class="is-total"><td>{{ __('p11.all_time') }}</td><td>{{ $m($d['all']) }}</td></tr>
            </table>
            <h3 class="tp-sec-title" style="margin-top:1rem"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> {{ __('p11.advance_in_total') }}</h3>
            <table class="tp-recon">
                <tr><td>{{ __('p11.advance_taken') }} ({{ $scopeLabel }})</td><td>{{ $m($f['advance_taken']) }}</td></tr>
                <tr><td>{{ __('p11.advance_recovered') }}</td><td>{{ $m($f['advance_recovered']) }}</td></tr>
                <tr class="is-total"><td>{{ __('p11.advance_outstanding') }} ({{ __('p11.all_time') }})</td><td class="{{ $f['advance_outstanding'] > 0 ? 'col-due' : '' }}">{{ $m($f['advance_outstanding']) }}</td></tr>
            </table>
            <p class="tp-note">{{ __('p11.advance_not_added') }}</p>
        </div>
    </div>
</div>

{{-- ===================== (a) salary, month by month ===================== --}}
<div id="tp-salary" class="tp-anchor">
<x-ui.table :paginator="$d['salary']" :title="__('p11.sec_salary').' · '.$scopeLabel" :per-page="false" :empty="__('p11.no_payslips')">
    <x-slot:head>
        <th>{{ __('ui.period') }}</th>
        <th class="col-num">{{ __('p11.basic') }}</th>
        <th class="col-num">{{ __('p11.allowances') }}</th>
        <th class="col-num">{{ __('p11.extra_duty_lines') }}</th>
        <th class="col-num">{{ __('ui.gross') }}</th>
        <th class="col-num">{{ __('ui.deductions') }}</th>
        <th class="col-num">{{ __('p11.advance_recovery') }}</th>
        <th class="col-num">{{ __('ui.net_pay') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('p11.paid_on_method') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($d['salary'] as $r)
        @php($p = $r['payslip'])
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $p->period }}</div>
                @if($r['items']->isNotEmpty())
                    <details class="tp-details no-print">
                        <summary>{{ __('p11.lines') }}</summary>
                        <ul>@foreach($r['items'] as $it)<li><span>{{ $it->name }}</span><span class="{{ $it->type === 'deduction' ? 'col-due' : '' }}">{{ $it->type === 'deduction' ? '−' : '' }}{{ $m($it->amount) }}</span></li>@endforeach</ul>
                    </details>
                @endif
            </td>
            <td class="col-num">{{ $m($p->basic_salary) }}</td>
            <td class="col-num">{{ $m($r['allowances']) }}</td>
            <td class="col-num">{{ $r['extras'] > 0 ? $m($r['extras']) : '—' }}</td>
            <td class="col-num">{{ $m($p->gross_earnings) }}</td>
            <td class="col-num">{{ $m($p->total_deductions) }}</td>
            <td class="col-num">{{ $p->advance_deduction > 0 ? '−'.$m($p->advance_deduction) : '—' }}</td>
            <td class="col-num"><b>{{ $m($p->net_pay) }}</b>@if($p->advance_deduction > 0)<div class="ui-cell-sub">{{ __('ui.payable_amount') }}: {{ $m($r['payable']) }}</div>@endif</td>
            <td><x-ui.badge :status="$p->status === 'paid' ? 'paid' : 'generated'" :label="$p->status === 'paid' ? __('ui.paid') : __('ui.generated')" /></td>
            <td>
                @if($p->status === 'paid')
                    {{ $p->paid_on?->format('d M Y') }}
                    <div class="ui-cell-sub">{{ $p->payment_method === 'cash' ? __('ui.cash') : ($p->payment_method === 'bank' ? __('p11.bank') : ucfirst((string) $p->payment_method)) }}@if($p->bankAccount) · {{ $p->bankAccount->label() }}@endif</div>
                @else — @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="$payslipUrl($p)" view-can="payroll.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
</div>

{{-- ===================== (b) extra work pay ===================== --}}
@if($extra)
@php($es = $extra['summary'])
<div id="tp-extra" class="tp-anchor">
<x-ui.table :title="__('p11.sec_extra').' · '.$scopeLabel" :serial="false" :per-page="false" :empty="__('p11.no_extra')">
    <x-slot:head>
        <th>{{ __('p11.kind') }}</th><th class="col-num">{{ __('p11.entries') }}</th><th class="col-num">{{ __('ui.total') }}</th>
        <th class="col-num">{{ __('p8.status_pending') }}</th><th class="col-num">{{ __('p8.status_in_payslip') }}</th><th class="col-num">{{ __('p8.status_paid') }}</th>
    </x-slot:head>
    @foreach($es['by_kind'] as $kind => $k)
        <tr>
            <td><div class="ui-cell-title">{{ __('p8.kind_'.$kind) }}</div><div class="ui-cell-sub">{{ __('p11.quantity') }}: {{ rtrim(rtrim(number_format($k['quantity'], 2, '.', ''), '0'), '.') }}</div></td>
            <td class="col-num" data-label="{{ __('p11.entries') }}">{{ $k['count'] }}</td>
            <td class="col-num" data-label="{{ __('ui.total') }}"><b>{{ $m($k['total']) }}</b></td>
            <td class="col-num" data-label="{{ __('p8.status_pending') }}">{{ $m($k['pending']) }}</td>
            <td class="col-num" data-label="{{ __('p8.status_in_payslip') }}">{{ $m($k['in_payslip']) }}</td>
            <td class="col-num" data-label="{{ __('p8.status_paid') }}">{{ $m($k['paid']) }}</td>
        </tr>
    @endforeach
    @if($es['by_kind'])
        @php($t = $es['totals'])
        <tr style="font-weight:800">
            <td>{{ __('ui.total') }}</td>
            <td class="col-num" data-label="{{ __('p11.entries') }}">{{ $t['count'] }}</td>
            <td class="col-num" data-label="{{ __('ui.total') }}">{{ $m($t['total']) }}</td>
            <td class="col-num" data-label="{{ __('p8.status_pending') }}">{{ $m($t['pending']) }}</td>
            <td class="col-num" data-label="{{ __('p8.status_in_payslip') }}">{{ $m($t['in_payslip']) }}</td>
            <td class="col-num" data-label="{{ __('p8.status_paid') }}">{{ $m($t['paid']) }}</td>
        </tr>
    @endif
</x-ui.table>
@if($es['totals']['awaiting'] > 0)
    <p class="tp-note"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> {{ __('p11.extra_pending_note', ['amount' => $m($es['totals']['awaiting'])]) }}</p>
@endif
@if(Route::has('payroll.extras.statement'))
    <p class="tp-note no-print"><a href="{{ route('payroll.extras.statement', ['staff' => $staff] + ($ctx->from() ? ['from' => $ctx->from(), 'to' => $ctx->to()] : [])) }}" target="_blank"><i class="fa-solid fa-file-lines" aria-hidden="true"></i> {{ __('p11.link_extra_statement') }}</a></p>
@endif
@if($es['flagged'] > 0)
    <p class="tp-note col-due"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('p11.extra_flagged', ['n' => $es['flagged']]) }}</p>
@endif

<x-ui.table :paginator="$extra['list']" :title="__('p11.extra_list')" :per-page="false" :empty="__('p11.no_extra')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p11.kind') }}</th><th>{{ __('ui.description') }}</th>
        <th class="col-num">{{ __('p11.qty_rate') }}</th><th class="col-num">{{ __('ui.amount') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('p11.paid_on_method') }}</th>
    </x-slot:head>
    @foreach($extra['list'] as $x)
        <x-ui.tr :loop="$loop">
            <td>{{ $x->pay_date?->format('d M Y') }}</td>
            <td>{{ __('p8.kind_'.$x->kind) }}</td>
            <td>{{ $x->description ?: '—' }}@if($x->flag_note)<div class="ui-cell-sub col-due">{{ $x->flag_note }}</div>@endif</td>
            <td class="col-num">{{ rtrim(rtrim(number_format((float) $x->quantity, 2, '.', ''), '0'), '.') }} × {{ $m($x->rate) }}</td>
            <td class="col-num"><b>{{ $m($x->amount) }}</b></td>
            <td>
                <x-ui.badge :tone="['pending' => 'warning', 'in_payslip' => 'info', 'paid' => 'success', 'cancelled' => 'danger'][$x->status] ?? 'muted'" :label="__('p8.status_'.$x->status)" />
                @if($x->status === 'pending')<div class="ui-cell-sub">{{ __('p11.pending_hint') }}</div>@endif
                @if($x->payslip_id && ($extra['periods'][$x->payslip_id] ?? null))<div class="ui-cell-sub"><a href="{{ $payslipUrl((object) ['id' => $x->payslip_id]) }}">{{ __('p11.in_payslip_of', ['period' => $extra['periods'][$x->payslip_id]]) }}</a></div>@endif
            </td>
            <td>@if($x->status === 'paid'){{ $x->paid_on?->format('d M Y') }}<div class="ui-cell-sub">{{ $x->method === 'cash' ? __('ui.cash') : ($x->method === 'bank' ? __('p11.bank') : ucfirst((string) $x->method)) }}</div>@else — @endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
</div>
@endif

{{-- ===================== (c) exam duty ===================== --}}
@if($duty)
<div id="tp-duty" class="tp-anchor">
    <div class="stat-grid tp-kpis">
        <div class="stat tp-kpi is-info"><div class="n">{{ $duty['counts']['assigned'] }}</div><div class="l"><i class="fa-solid fa-clipboard-user" aria-hidden="true"></i>{{ __('p8.status_assigned') }}</div></div>
        <div class="stat tp-kpi is-success"><div class="n">{{ $duty['counts']['attended'] }}</div><div class="l"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ __('p8.status_attended') }}</div></div>
        <div class="stat tp-kpi {{ $duty['counts']['absent'] > 0 ? 'is-danger' : '' }}"><div class="n">{{ $duty['counts']['absent'] }}</div><div class="l"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i>{{ __('p8.status_absent') }}</div></div>
    </div>
    @if(Route::has('exam.duties.slip'))
        @can('examination.view')
            <p class="tp-note no-print"><a href="{{ route('exam.duties.slip', $staff->id) }}" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i> {{ __('p11.link_duty_slip') }}</a></p>
        @endcan
    @endif
    <x-ui.table :paginator="$duty['list']" :title="__('p11.sec_duty').' · '.$scopeLabel" :per-page="false" :empty="__('p11.no_duty')">
        <x-slot:head>
            <th>{{ __('p11.exam') }}</th><th>{{ __('ui.date') }}</th><th>{{ __('p11.room') }}</th><th>{{ __('p11.role') }}</th>
            <th>{{ __('ui.status') }}</th><th class="col-num">{{ __('ui.amount') }}</th>
        </x-slot:head>
        @foreach($duty['list'] as $r)
            @php($du = $r['duty'])
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $r['exam'] }}</div>@if($du->shift)<div class="ui-cell-sub">{{ $du->shift }}</div>@endif</td>
                <td>{{ $du->duty_date?->format('d M Y') }}<div class="ui-cell-sub" dir="ltr">{{ $du->timeLabel() }}</div></td>
                <td>{{ $r['room'] }}</td>
                <td>{{ __('p8.role_'.$du->role) }}</td>
                <td><x-ui.badge :tone="['assigned' => 'info', 'attended' => 'success', 'absent' => 'danger', 'cancelled' => 'muted'][$du->status] ?? 'muted'" :label="__('p8.status_'.$du->status)" /></td>
                <td class="col-num">
                    @if($r['pay'])
                        <b>{{ $m($r['pay']->amount) }}</b>
                        <div class="ui-cell-sub">{{ __('p8.status_'.$r['pay']->status) }}</div>
                    @else — @endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</div>
@endif

{{-- ===================== (d) advances ===================== --}}
@if($adv)
<div id="tp-advances" class="tp-anchor">
    <div class="tp-money">
        <div><div class="k">{{ __('p11.advance_taken') }} · {{ $scopeLabel }}</div><div class="v">{{ $m($f['advance_taken']) }}</div><div class="k">{{ __('p11.n_advances', ['n' => $f['advance_count']]) }}</div></div>
        <div><div class="k">{{ __('p11.advance_recovered') }}</div><div class="v">{{ $m($f['advance_recovered']) }}</div></div>
        <div class="tp-owed {{ $f['advance_outstanding'] > 0 ? '' : 'is-clear' }}">
            <div class="k"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('p11.advance_outstanding') }} · {{ __('p11.all_time') }}</div>
            <div class="v {{ $f['advance_outstanding'] > 0 ? 'col-due' : 'col-ok' }}">{{ $m($f['advance_outstanding']) }}</div>
        </div>
        @if($f['advance_pending'] > 0)
            <div><div class="k">{{ __('p11.advance_pending') }}</div><div class="v">{{ $m($f['advance_pending']) }}</div></div>
        @endif
    </div>

    <x-ui.table :paginator="$adv['list']" :title="__('p11.sec_advances').' · '.$scopeLabel" :per-page="false" :empty="__('p11.no_advances')">
        <x-slot:head>
            <th>{{ __('ui.date') }}</th><th class="col-num">{{ __('ui.amount') }}</th><th>{{ __('ui.reason') }}</th><th>{{ __('ui.status') }}</th>
            <th class="col-num">{{ __('p11.recovered') }}</th><th class="col-num">{{ __('p11.remaining') }}</th>
        </x-slot:head>
        @foreach($adv['list'] as $a)
            @php($rem = $a->status === 'approved' ? $a->outstandingAmount() : 0)
            <x-ui.tr :loop="$loop">
                <td>{{ $a->requested_at?->format('d M Y') }}</td>
                <td class="col-num"><b>{{ $m($a->amount) }}</b></td>
                <td>{{ $a->reason ?: '—' }}@if($a->review_note)<div class="ui-cell-sub">{{ $a->review_note }}</div>@endif</td>
                <td><x-ui.badge :status="$a->status" /></td>
                <td class="col-num">{{ $a->status === 'approved' ? $m($a->recovered_amount) : '—' }}</td>
                <td class="col-num {{ $rem > 0 ? 'col-due' : '' }}">{{ $a->status === 'approved' ? $m($rem) : '—' }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>

    @if($adv['recoveries']->total() > 0)
        <x-ui.table :paginator="$adv['recoveries']" :title="__('p11.advance_instalments')" :per-page="false">
            <x-slot:head>
                <th>{{ __('ui.period') }}</th><th class="col-num">{{ __('p11.held_back') }}</th><th class="col-num">{{ __('ui.net_pay') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('p11.paid_on') }}</th>
            </x-slot:head>
            @foreach($adv['recoveries'] as $p)
                <x-ui.tr :loop="$loop">
                    <td><div class="ui-cell-title"><a href="{{ $payslipUrl($p) }}">{{ $p->period }}</a></div></td>
                    <td class="col-num"><b>{{ $m($p->advance_deduction) }}</b></td>
                    <td class="col-num">{{ $m($p->net_pay) }}</td>
                    <td>@if($p->status === 'paid')<x-ui.badge tone="success" :label="__('p11.recovered')" />@else<x-ui.badge tone="warning" :label="__('p11.scheduled')" />@endif</td>
                    <td>{{ $p->paid_on?->format('d M Y') ?? '—' }}</td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
    @endif
</div>
@endif
