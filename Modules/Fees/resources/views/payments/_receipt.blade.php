{{--
    ONE fee receipt (the school's configurable design: logo, accent, signature line, footer note).
    Used by the single receipt page and by the bulk print page, so the two can never drift.
    Needs $payment (assignment.student, assignment.master.type and receiver loaded) and optionally $template.
--}}
@php $template = $template ?? \Modules\Fees\Models\FeeReceiptTemplate::current(); @endphp
<div class="card receipt-card">
    <div class="brand" style="text-align:center;margin-bottom:1rem">
        @if($template->logo_path)
            <img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="" style="max-height:60px;object-fit:contain;margin-bottom:6px">
        @endif
        <h2 style="margin:0">{{ \App\Support\School::name() }}</h2>
        <div class="receipt-sub" style="color:var(--muted)">{{ __('ui.receipt') }}</div>
    </div>
    <table>
        <tbody>
        <tr><th>{{ __('a4.receipt_no') }}</th><td>{{ $payment->receipt_no }}</td></tr>
        <tr><th>{{ __('ui.name') }}</th><td>{{ $payment->assignment->student->full_name ?? '—' }}</td></tr>
        <tr><th>{{ __('a4.fee') }}</th><td>{{ $payment->assignment->master->type->name ?? '—' }}</td></tr>
        <tr><th>{{ __('ui.amount') }}</th><td>{{ number_format($payment->amount, 2) }}</td></tr>
        <tr><th>{{ __('a4.fine') }}</th><td>{{ number_format($payment->fine, 2) }}</td></tr>
        <tr><th>{{ __('a4.discount') }}</th><td>{{ number_format($payment->discount, 2) }}</td></tr>
        <tr><th>{{ __('ui.total') }}</th><td>{{ number_format($payment->amount + $payment->fine, 2) }}</td></tr>
        <tr><th>{{ __('a4.pay_method') }}</th><td>{{ $payment->method }}</td></tr>
        <tr><th>{{ __('ui.transaction_reference') }}</th><td>{{ $payment->reference ?? '—' }}</td></tr>
        <tr><th>{{ __('a4.received_by') }}</th><td>{{ $payment->receiver->name ?? 'System' }}</td></tr>
        <tr><th>{{ __('ui.date') }}</th><td>{{ $payment->paid_on->format('d M Y') }}</td></tr>
        <tr><th>{{ __('ui.recorded_at') }}</th><td>{{ $payment->created_at->format('d M Y, h:i A') }}</td></tr>
        </tbody>
    </table>

    @if($template->show_signature_line)
        <div class="receipt-sign" style="margin-top:2.5rem;text-align:right">
            <div style="display:inline-block;border-top:1.5px solid #475569;padding-top:6px;font-size:.85rem;color:#475569;font-weight:600">
                {{ $template->signature_label ?: 'Authorized Signature' }}
            </div>
        </div>
    @endif

    @if($template->footer_note)
        <div class="receipt-foot" style="margin-top:1rem;text-align:center;font-size:.8rem;color:var(--muted)">{{ $template->footer_note }}</div>
    @endif
</div>
