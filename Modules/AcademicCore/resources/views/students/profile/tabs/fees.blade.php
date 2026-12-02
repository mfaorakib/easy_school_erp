@php
    $money = fn ($n) => number_format((float) $n, 2);
    $all = $d['allTotals'];
    $sc = $d['scopeTotals'];
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $clear = $d['outstanding'] <= 0;
    // The automatic late-fine column only exists while the school has "Automatic late fines" on (Fees -> Fee rules);
    // otherwise FeeService::balance() reports 0 for it on every line.
    $lateOn = class_exists(\Modules\Fees\Services\FeeRules::class) && app(\Modules\Fees\Services\FeeRules::class)->autoLateFine();
@endphp

{{-- the one figure: everything still owed, whatever session it belongs to --}}
<div class="card sp-outstanding {{ $clear ? 'is-clear' : '' }}">
    <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;justify-content:space-between">
        <div>
            <div class="ui-cell-sub" style="font-weight:700;text-transform:uppercase;letter-spacing:.06em">{{ __('p5.total_outstanding') }}</div>
            <div class="sp-figure {{ $clear ? '' : 'is-due' }}">{{ $money($d['outstanding']) }}</div>
            <div class="ui-cell-sub">
                {{ __('p5.fee_due_all') }} {{ $money($all['due']) }}
                @if($all['late'] > 0) · {{ __('p5.late_fines') }} {{ $money($all['late']) }}@endif
                @if($d['pendingFines'] > 0) · {{ __('p5.pending_fines') }} {{ $money($d['pendingFines']) }}@endif
            </div>
        </div>
        <div class="no-print" style="display:flex;gap:.5rem;flex-wrap:wrap">
            @if(Route::has('fees.collect.index'))
                @can('fees.collect')
                    <a class="btn btn-success" href="{{ route('fees.collect.index', ['student_id' => $student->id]) }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('p5.act_collect') }}</a>
                @endcan
            @endif
            @if(Route::has('fees.payments.receipts.print'))
                <a class="btn btn-ghost" target="_blank" href="{{ route('fees.payments.receipts.print', ['scope' => 'student', 'student_id' => $student->id]) }}"><i class="fa-solid fa-receipt" aria-hidden="true"></i>{{ __('p5.print_all_receipts') }}</a>
            @endif
        </div>
    </div>
</div>

{{-- the viewed session (or all of them) --}}
<div class="card">
    <h3 class="sp-sec-title">{{ $scopeTitle }}</h3>
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ $money($sc['billed']) }}</div><div class="l">{{ __('p5.billed') }}</div></div>
        <div class="stat"><div class="n">{{ $money($sc['discount']) }}</div><div class="l">{{ __('p5.discounts') }}</div></div>
        <div class="stat"><div class="n">{{ $money($sc['paid']) }}</div><div class="l">{{ __('p5.paid') }}</div></div>
        <div class="stat"><div class="n {{ $sc['due'] > 0 ? 'col-due' : '' }}">{{ $money($sc['due']) }}</div><div class="l">{{ __('p5.due') }}</div></div>
    </div>
</div>

{{-- every session at a glance --}}
<x-ui.table :title="__('p5.fees_by_year')" :empty="__('p5.no_fees')">
    <x-slot:head>
        <th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.class') }} · {{ __('p5.section') }}</th>
        <th class="col-num">{{ __('p5.billed') }}</th><th class="col-num">{{ __('p5.discounts') }}</th><th class="col-num">{{ __('p5.paid') }}</th><th class="col-num">{{ __('p5.due') }}</th>
    </x-slot:head>
    @foreach($d['perYear'] as $row)
        <x-ui.tr :loop="$loop" :class="$row['year_id'] === $ctx->yearId ? 'is-picked' : ''">
            <td><div class="ui-cell-title">{{ $row['year'] }}</div></td>
            <td>{{ $row['placement'] }}</td>
            <td class="col-num">{{ $money($row['billed']) }}</td>
            <td class="col-num">{{ $money($row['discount']) }}</td>
            <td class="col-num">{{ $money($row['paid']) }}</td>
            <td class="col-num {{ $row['due'] > 0 ? 'col-due' : '' }}">{{ $money($row['due']) }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- the ledger: one line per fee --}}
<x-ui.table :paginator="$d['ledger']" :title="__('p5.fee_ledger').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_fees')">
    <x-slot:head>
        <th>{{ __('p5.fee') }}</th><th>{{ __('p5.academic_year') }}</th>
        <th class="col-num">{{ __('p5.billed') }}</th><th class="col-num">{{ __('p5.discounts') }}</th><th class="col-num">{{ __('p5.net') }}</th>
        <th class="col-num">{{ __('p5.paid') }}</th><th class="col-num">{{ __('p5.due') }}</th>@if($lateOn)<th class="col-num">{{ __('p5.late_fine') }}</th>@endif<th>{{ __('ui.status') }}</th>
    </x-slot:head>
    @foreach($d['ledger'] as $row)
        @php($b = $row['balance'])
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $row['assignment']->master?->type?->name ?? '—' }}</div>
                @if($row['assignment']->master?->due_date)<div class="ui-cell-sub">{{ __('p5.due_date') }} {{ $row['assignment']->master->due_date->format('d M Y') }}</div>@endif
            </td>
            <td>{{ $ctx->yearTitle((int) $row['assignment']->academic_year_id) }}</td>
            <td class="col-num">{{ $money($b['amount']) }}</td>
            <td class="col-num">{{ $money($b['discount']) }}</td>
            <td class="col-num">{{ $money($b['net']) }}</td>
            <td class="col-num">{{ $money($b['settled']) }}</td>
            <td class="col-num {{ $b['due'] > 0 ? 'col-due' : '' }}">{{ $money($b['due']) }}</td>
            @if($lateOn)<td class="col-num">{{ $b['fineDue'] > 0 ? $money($b['fineDue']) : '—' }}</td>@endif
            <td><x-ui.badge :status="$b['status']" :label="__('p5.fee_status_'.$b['status'])" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- receipts --}}
<x-ui.table :paginator="$d['payments']" :title="__('p5.payments').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_payments')">
    <x-slot:head>
        <th>{{ __('p5.receipt') }}</th><th>{{ __('ui.date') }}</th><th>{{ __('p5.fee') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th><th class="col-num">{{ __('p5.fine') }}</th><th class="col-num">{{ __('p5.refunded') }}</th>
        <th>{{ __('p5.method') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($d['payments'] as $p)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $p->receipt_no ?: '#'.$p->id }}</div></td>
            <td>{{ $p->paid_on?->format('d M Y') }}</td>
            <td>{{ $d['feeNames'][$p->fee_assignment_id] ?? '—' }}</td>
            <td class="col-num">{{ $money($p->amount) }}@if((float) $p->discount > 0)<div class="ui-cell-sub">− {{ $money($p->discount) }} {{ __('p5.discount') }}</div>@endif</td>
            <td class="col-num">{{ (float) $p->fine > 0 ? $money($p->fine) : '—' }}</td>
            <td class="col-num">{{ (float) $p->refunded_amount > 0 ? $money($p->refunded_amount) : '—' }}</td>
            <td>{{ $p->method ?: '—' }}@if($p->reference)<div class="ui-cell-sub">{{ $p->reference }}</div>@endif</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('fees.payments.receipt', $p)" view-can="fees.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- one-off fines --}}
<x-ui.table :paginator="$d['fines']" :title="__('p5.fines').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_fines')">
    <x-slot:head>
        <th>{{ __('p5.reason') }}</th><th>{{ __('ui.date') }}</th><th>{{ __('p5.academic_year') }}</th><th class="col-num">{{ __('ui.amount') }}</th><th>{{ __('ui.status') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($d['fines'] as $f)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $f->reason ?: '—' }}</div>
                @if($f->reference_name)<div class="ui-cell-sub">{{ __('p12.reference_short') }}: {{ $f->reference_name }}</div>@endif
                @if($f->waived_at && $f->waive_reason)<div class="ui-cell-sub">{{ __('a4.waive_reason') }}: {{ $f->waive_reason }}@if($f->waive_reference_name) · {{ __('p12.reference_short') }}: {{ $f->waive_reference_name }}@endif</div>@endif
            </td>
            <td>{{ $f->fine_date?->format('d M Y') }}</td>
            <td>{{ $ctx->yearTitle((int) $f->academic_year_id) }}</td>
            <td class="col-num">{{ $money($f->amount) }}</td>
            <td><x-ui.badge :status="$f->status()" :tone="['collected' => 'success', 'waived' => 'info', 'pending' => 'danger'][$f->status()] ?? 'muted'" :label="__('p5.fine_status_'.$f->status())" /></td>
            <td class="ui-actions-cell">
                @if(Route::has('fees.fines.show'))<x-ui.row-actions :view="route('fees.fines.show', $f)" view-can="fees.view" />@endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- stipends / scholarships paid to the student --}}
@if($d['stipends'] !== null && $d['stipends']->isNotEmpty())
    <x-ui.table :title="__('p5.stipends')">
        <x-slot:head>
            <th>{{ __('p5.programme') }}</th><th>{{ __('p5.academic_year') }}</th><th class="col-num">{{ __('p5.per_instalment') }}</th><th class="col-num">{{ __('p5.paid_out') }}</th><th>{{ __('ui.status') }}</th>
        </x-slot:head>
        @foreach($d['stipends'] as $s)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $s->program?->name ?? '—' }}</div></td>
                <td>{{ $ctx->yearTitle((int) $s->academic_year_id) }}</td>
                <td class="col-num">{{ $money($s->instalmentAmount()) }}</td>
                <td class="col-num">{{ $money($s->paid_sum ?? 0) }}</td>
                <td><x-ui.badge :status="$s->status" /></td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif

{{-- opening balances (the unpaid fees themselves are already in the ledger above) --}}
@if($d['carry']->isNotEmpty())
    <x-ui.table :title="__('p5.carried_forward')">
        <x-slot:head>
            <th>{{ __('p5.from_year') }}</th><th>{{ __('p5.academic_year') }}</th><th class="col-num">{{ __('ui.amount') }}</th><th class="col-num">{{ __('p5.paid') }}</th><th>{{ __('ui.notes') }}</th>
        </x-slot:head>
        @foreach($d['carry'] as $c)
            <x-ui.tr :loop="$loop">
                <td>{{ $ctx->yearTitle((int) $c->from_year_id) }}</td>
                <td>{{ $ctx->yearTitle((int) $c->academic_year_id) }}</td>
                <td class="col-num">{{ $money($c->amount) }}</td>
                <td class="col-num">{{ $money($c->paid) }}</td>
                <td>{{ $c->note ?: '—' }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
    <p class="sp-note">{{ __('p5.carry_note') }}</p>
@endif
