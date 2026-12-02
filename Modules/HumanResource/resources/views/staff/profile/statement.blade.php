{{--
    Printable earnings statement of one staff member for a period — for a loan application or a tax return.
    Plain HTML + tables so the same markup is what BanglaPdf turns into the PDF ($pdf = true drops the screen
    toolbar). Every figure is the stored one: payslips as generated and paid, extra pay and advances as recorded.
    Needs: $staff, $figures, $payslips, $extraByPayslip, $extras, $summary, $advances, $from, $to, $title, $backUrl, $pdf.
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $pdf = $pdf ?? false;
    $m = fn ($v) => number_format((float) $v, 2);
    $day = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d M Y') : '…';
    $f = $figures;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page{size:A4;margin:10mm}
        *{box-sizing:border-box}
        body{margin:0;background:#e5e7eb;font-family:'Segoe UI',system-ui,'Noto Sans Bengali','Noto Sans Arabic',sans-serif;color:#0f172a;font-size:13px}
        .toolbar{background:#111827;color:#fff;padding:.7rem 1.2rem;display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between}
        .toolbar h1{font-size:1rem;margin:0;font-weight:600}
        .toolbar form{display:inline-flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin:0}
        .toolbar input[type=date]{border:0;border-radius:8px;padding:.45rem .6rem;min-height:40px;font-family:inherit}
        .toolbar a,.toolbar button{border:0;border-radius:8px;padding:.5rem 1rem;min-height:40px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;color:#fff;background:#374151;display:inline-block;font-family:inherit}
        .toolbar .go{background:#4f46e5}.toolbar .pdf{background:#047857}
        .sheet{max-width:900px;margin:20px auto;padding:0 16px}
        .page{background:#fff;padding:10mm;border:1px solid #e5e7eb}
        h2.school{margin:0;font-size:1.25rem;text-align:center}
        h3{margin:.9rem 0 .3rem;font-size:1rem}
        .sub{text-align:center;margin:.15rem 0 .8rem;color:#475569}
        table.grid{width:100%;border-collapse:collapse;margin-bottom:.6rem}
        table.grid th,table.grid td{border:1px solid #94a3b8;padding:4px 6px;text-align:start;vertical-align:top}
        table.grid th{background:#f1f5f9;font-weight:600}
        table.grid tr.total td,table.grid tr.total th{background:#ecfdf5;font-weight:800;font-size:1.05em}
        .num{text-align:end !important}
        .muted{color:#64748b;font-size:.85em}
        .due{color:#b91c1c;font-weight:700}
        .sign{margin-top:2.2rem;width:100%}
        .sign td{width:40%;padding-top:1.6rem;border-top:1px solid #0f172a;text-align:center;font-size:.85rem}
        .sign td.gap{border:0;width:20%}
        .empty{padding:1rem;text-align:center;color:#64748b}
        @media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;max-width:none;padding:0}.page{border:0;padding:0}}
    </style>
</head>
<body>
    @unless($pdf)
        <div class="toolbar">
            <h1>{{ $title }}</h1>
            <div>
                <form method="GET" action="{{ route('hr.staff.earnings.print', $staff) }}">
                    <label>{{ __('p11.stmt_from') }} <input type="date" name="from" value="{{ $from }}"></label>
                    <label>{{ __('p11.stmt_to') }} <input type="date" name="to" value="{{ $to }}"></label>
                    <button type="submit">{{ __('p11.show') }}</button>
                </form>
                <a href="{{ $backUrl }}">{{ $rtl ? '→' : '←' }} {{ __('ui.back') }}</a>
                <button type="button" class="go" onclick="window.print()">{{ __('ui.print') }}</button>
                <a class="pdf" href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}" target="_blank">{{ __('p11.view_pdf') }}</a>
                <a class="pdf" href="{{ request()->fullUrlWithQuery(['format' => 'pdf', 'download' => 1]) }}">{{ __('p11.download_pdf') }}</a>
            </div>
        </div>
    @endunless

    <div class="sheet">
        <div class="page">
            <h2 class="school">{{ \App\Support\School::name() }}</h2>
            <div class="sub"><strong>{{ __('p11.statement_heading') }}</strong>
                — @if($from || $to){{ $day($from) }} → {{ $day($to) }}@else{{ __('p11.all_time') }}@endif
            </div>

            <table class="grid">
                <tr><th style="width:22%">{{ __('ui.staff') }}</th><td>{{ $staff->displayName() }}</td><th style="width:20%">{{ __('a2.staff_no') }}</th><td>{{ $staff->staff_no ?: '—' }}</td></tr>
                <tr><th>{{ __('a2.designation') }}</th><td>{{ $staff->designation?->title ?: '—' }}</td><th>{{ __('a2.department') }}</th><td>{{ $staff->department?->name ?: '—' }}</td></tr>
                <tr><th>{{ __('a2.date_of_joining') }}</th><td>{{ $staff->date_of_joining?->format('d M Y') ?: '—' }}</td><th>{{ __('ui.bank_account_no') }}</th><td dir="ltr">{{ $staff->bank_account_no ?: '—' }}</td></tr>
            </table>

            {{-- The total, and how it adds up --}}
            <h3>{{ __('p11.total_received') }}</h3>
            <table class="grid">
                <tr><td>{{ __('p11.salary_paid') }}</td><td class="num">{{ $m($f['salary_paid']) }}</td></tr>
                <tr><td>{{ __('p11.extra_in_payslips') }}</td><td class="num">{{ $m($f['extra_in_payslips']) }}</td></tr>
                <tr><td>{{ __('p11.extra_standalone') }}</td><td class="num">{{ $m($f['extra_standalone']) }}</td></tr>
                <tr class="total"><th>{{ __('p11.total_received') }}</th><th class="num">{{ $m($f['received']) }}</th></tr>
                <tr><td class="muted">{{ __('p11.less_advance_kept') }}</td><td class="num muted">− {{ $m($f['recovered']) }}</td></tr>
                <tr><td class="muted">{{ __('p11.cash_handed_over') }}</td><td class="num muted">{{ $m($f['cash']) }}</td></tr>
            </table>
            <p class="muted">{{ __('p11.no_double_count') }}</p>

            {{-- Salary, month by month --}}
            <h3>{{ __('p11.sec_salary') }}</h3>
            @if($payslips->isEmpty())
                <div class="empty">{{ __('p11.no_payslips') }}</div>
            @else
                <table class="grid">
                    <thead><tr>
                        <th style="width:2.2rem">#</th><th>{{ __('ui.period') }}</th>
                        <th class="num">{{ __('ui.gross') }}</th><th class="num">{{ __('p11.extra_duty_lines') }}</th><th class="num">{{ __('ui.deductions') }}</th>
                        <th class="num">{{ __('p11.advance_recovery') }}</th><th class="num">{{ __('ui.net_pay') }}</th><th>{{ __('ui.status') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($payslips as $p)
                            @php($ex = (float) ($extraByPayslip[$p->id] ?? 0))
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $p->period }}</td>
                                <td class="num">{{ $m($p->gross_earnings) }}</td>
                                <td class="num">{{ $ex > 0 ? $m($ex) : '—' }}</td>
                                <td class="num">{{ $m($p->total_deductions) }}</td>
                                <td class="num">{{ $p->advance_deduction > 0 ? $m($p->advance_deduction) : '—' }}</td>
                                <td class="num"><b>{{ $m($p->net_pay) }}</b></td>
                                <td>{{ $p->status === 'paid' ? __('ui.paid') : __('ui.generated') }}@if($p->paid_on) <span class="muted">{{ $p->paid_on->format('d M Y') }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr>
                        <th colspan="2">{{ __('p11.paid_only') }} ({{ $f['paid_count'] }})</th>
                        <th class="num">{{ $m($f['gross']) }}</th><th class="num">{{ $m($f['extra_in_payslips']) }}</th><th class="num">{{ $m($f['deductions']) }}</th>
                        <th class="num">{{ $m($f['recovered']) }}</th><th class="num">{{ $m($f['net']) }}</th><th></th>
                    </tr></tfoot>
                </table>
            @endif

            {{-- Extra work --}}
            @if($summary && $summary['by_kind'])
                <h3>{{ __('p11.sec_extra') }}</h3>
                @php($t = $summary['totals'])
                <table class="grid">
                    <thead><tr>
                        <th>{{ __('p11.kind') }}</th><th class="num">{{ __('p11.entries') }}</th><th class="num">{{ __('ui.total') }}</th>
                        <th class="num">{{ __('p8.status_pending') }}</th><th class="num">{{ __('p8.status_in_payslip') }}</th><th class="num">{{ __('p8.status_paid') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($summary['by_kind'] as $kind => $k)
                            <tr><td>{{ __('p8.kind_'.$kind) }}</td><td class="num">{{ $k['count'] }}</td><td class="num">{{ $m($k['total']) }}</td>
                                <td class="num">{{ $m($k['pending']) }}</td><td class="num">{{ $m($k['in_payslip']) }}</td><td class="num">{{ $m($k['paid']) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr>
                        <th>{{ __('ui.total') }}</th><th class="num">{{ $t['count'] }}</th><th class="num">{{ $m($t['total']) }}</th>
                        <th class="num">{{ $m($t['pending']) }}</th><th class="num">{{ $m($t['in_payslip']) }}</th><th class="num">{{ $m($t['paid']) }}</th>
                    </tr></tfoot>
                </table>
            @endif

            {{-- Advances --}}
            @if($advances->isNotEmpty() || $f['advance_outstanding'] > 0)
                <h3>{{ __('p11.sec_advances') }}</h3>
                @if($advances->isNotEmpty())
                    <table class="grid">
                        <thead><tr>
                            <th>{{ __('ui.date') }}</th><th class="num">{{ __('ui.amount') }}</th><th>{{ __('ui.reason') }}</th><th>{{ __('ui.status') }}</th>
                            <th class="num">{{ __('p11.recovered') }}</th><th class="num">{{ __('p11.remaining') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach($advances as $a)
                                <tr>
                                    <td>{{ $a->requested_at?->format('d M Y') }}</td>
                                    <td class="num">{{ $m($a->amount) }}</td>
                                    <td>{{ $a->reason ?: '—' }}</td>
                                    <td>{{ __('p11.adv_'.$a->status) }}</td>
                                    <td class="num">{{ $a->status === 'approved' ? $m($a->recovered_amount) : '—' }}</td>
                                    <td class="num {{ $a->status === 'approved' && $a->outstandingAmount() > 0 ? 'due' : '' }}">{{ $a->status === 'approved' ? $m($a->outstandingAmount()) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                <table class="grid">
                    <tr><td>{{ __('p11.advance_taken') }}</td><td class="num">{{ $m($f['advance_taken']) }}</td></tr>
                    <tr><td>{{ __('p11.advance_recovered') }}</td><td class="num">{{ $m($f['advance_recovered']) }}</td></tr>
                    <tr class="total"><th>{{ __('p11.advance_outstanding') }} ({{ __('p11.all_time') }})</th><th class="num {{ $f['advance_outstanding'] > 0 ? 'due' : '' }}">{{ $m($f['advance_outstanding']) }}</th></tr>
                </table>
            @endif

            <table class="sign"><tr>
                <td>{{ __('p11.sign_accountant') }}</td><td class="gap"></td>
                <td>{{ __('p11.sign_principal') }}</td>
            </tr></table>
            <p class="muted" style="margin-top:.8rem">{{ __('p11.printed_on', ['date' => now()->format('d M Y H:i')]) }}</p>
        </div>
    </div>
</body>
</html>
