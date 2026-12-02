{{--
    ONE payslip, as a printable document: school, staff, earnings and deductions, gross / net,
    paid status and the signature lines. Used by the single payslip page and by the bulk print
    page, so the two can never drift. Needs $payslip (staff.designation, staff.department, items).
    Every figure is the stored one — nothing is recomputed here.
--}}
@php
    $staff = $payslip->staff;
    $earnings = $payslip->items->where('type', 'earning')->values();
    $deductions = $payslip->items->where('type', 'deduction')->values();
@endphp
<div class="slip">
    <table class="slip-head">
        <tr>
            <td>
                <div class="slip-school">{{ \App\Support\School::name() }}</div>
                <div class="slip-sub">{{ __('ui.payslip') }}</div>
            </td>
            <td class="slip-period"><span>{{ __('ui.period') }}</span><br><strong>{{ $payslip->period }}</strong></td>
        </tr>
    </table>

    <table class="slip-who">
        <tr>
            <th>{{ __('ui.staff') }}</th><td>{{ $staff?->displayName() ?? '—' }}</td>
            <th>{{ __('p3.staff_no') }}</th><td>{{ $staff?->staff_no ?: '—' }}</td>
        </tr>
        <tr>
            <th>{{ __('p3.designation') }}</th><td>{{ $staff?->designation?->title ?: '—' }}</td>
            <th>{{ __('p3.department') }}</th><td>{{ $staff?->department?->name ?: '—' }}</td>
        </tr>
    </table>

    <table class="slip-cols">
        <tr>
            <td class="slip-col">
                <table class="slip-lines">
                    <thead><tr><th>{{ __('ui.earnings') }}</th><th class="num">{{ __('ui.amount') }}</th></tr></thead>
                    <tbody>
                    @forelse($earnings as $item)
                        <tr><td>{{ $item->name }}</td><td class="num">{{ number_format($item->amount, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="2">—</td></tr>
                    @endforelse
                    </tbody>
                    <tfoot><tr><th>{{ __('ui.gross') }}</th><th class="num">{{ number_format($payslip->gross_earnings, 2) }}</th></tr></tfoot>
                </table>
            </td>
            <td class="slip-col">
                <table class="slip-lines">
                    <thead><tr><th>{{ __('ui.deductions') }}</th><th class="num">{{ __('ui.amount') }}</th></tr></thead>
                    <tbody>
                    @forelse($deductions as $item)
                        <tr><td>{{ $item->name }}</td><td class="num">{{ number_format($item->amount, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="2">—</td></tr>
                    @endforelse
                    </tbody>
                    <tfoot><tr><th>{{ __('ui.deductions') }}</th><th class="num">{{ number_format($payslip->total_deductions, 2) }}</th></tr></tfoot>
                </table>
            </td>
        </tr>
    </table>

    <table class="slip-totals">
        <tr>
            <th width="22%">{{ __('ui.gross') }}</th><td width="28%">{{ number_format($payslip->gross_earnings, 2) }}</td>
            <th width="22%">{{ __('ui.deductions') }}</th><td width="28%">{{ number_format($payslip->total_deductions, 2) }}</td>
        </tr>
        <tr>
            <th>{{ __('ui.net_pay') }}</th><td class="is-net" @if($payslip->advance_deduction <= 0) colspan="3" @endif>{{ number_format($payslip->net_pay, 2) }}</td>
            @if($payslip->advance_deduction > 0)
                <th>{{ __('ui.advance_deduction') }}</th><td>{{ number_format($payslip->advance_deduction, 2) }}</td>
            @endif
        </tr>
        @if($payslip->advance_deduction > 0)
            <tr>
                <th colspan="3">{{ __('ui.payable_amount') }}</th><td class="is-net">{{ number_format($payslip->payableAmount(), 2) }}</td>
            </tr>
        @endif
    </table>

    <div class="slip-status">
        <b>{{ __('ui.status') }}:</b> {{ $payslip->isPaid() ? __('ui.paid') : __('ui.generated') }}
        @if($payslip->isPaid())
            · {{ __('a3.paid_on') }}: {{ $payslip->paid_on?->format('d M Y') }} — {{ $payslip->payment_method }}
        @endif
    </div>
    @if($payslip->note)
        <div class="slip-note">{{ __('a3.note') }}: {{ $payslip->note }}</div>
    @endif

    <table class="slip-sign">
        <tr>
            <td><div class="slip-signline">{{ __('p3.employee_signature') }}</div></td>
            <td><div class="slip-signline">{{ __('p3.authorized_signature') }}</div></td>
        </tr>
    </table>
    <div class="slip-foot">{{ __('p3.printed_on', ['date' => now()->format('d M Y')]) }}</div>
</div>
