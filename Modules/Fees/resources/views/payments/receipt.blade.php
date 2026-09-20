@extends('layouts.admin')
@section('title', __('ui.receipt'))

@php
    $template   = $template ?? \Modules\Fees\Models\FeeReceiptTemplate::current();
    $accent     = $template->accent_color ?: '#0f766e';
    $fontStack  = match ($template->font_family ?? 'sans') {
        'serif'   => "Georgia,'Times New Roman',serif",
        'elegant' => "'Book Antiqua','Palatino Linotype',Georgia,serif",
        default   => "'Segoe UI',system-ui,sans-serif",
    };
@endphp

@section('content')
<style>
    @media print{.page-head a,.btn,.sidebar,header,.topbar,.no-print{display:none}}
    .receipt-card{font-family:{{ $fontStack }}}
    .receipt-card th{color:{{ $accent }}}
    .receipt-card .brand h2{color:{{ $accent }}}
</style>

<div class="page-head no-print">
    <h1>{{ __('ui.receipt') }} — {{ $payment->receipt_no }}</h1>
    @unless($preview ?? false)
    <a class="btn btn-ghost" href="{{ route('fees.collect.index', ['student_id' => $payment->assignment->student_id]) }}">{{ __('ui.back') }}</a>
    @endunless
</div>

<div class="card receipt-card" style="max-width:560px;border-top:4px solid {{ $accent }}">
    <div class="brand" style="text-align:center;margin-bottom:1rem">
        @if($template->logo_path)
            <img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="" style="max-height:60px;object-fit:contain;margin-bottom:6px">
        @endif
        <h2 style="margin:0">{{ \Modules\Builder\Models\SiteSetting::current()->site_name }}</h2>
        <div style="color:var(--muted)">{{ __('ui.receipt') }}</div>
    </div>
    <table>
        <tbody>
        <tr><th>Receipt No</th><td>{{ $payment->receipt_no }}</td></tr>
        <tr><th>{{ __('ui.name') }}</th><td>{{ $payment->assignment->student->full_name ?? '—' }}</td></tr>
        <tr><th>Fee</th><td>{{ $payment->assignment->master->type->name ?? '—' }}</td></tr>
        <tr><th>{{ __('ui.amount') }}</th><td>{{ number_format($payment->amount, 2) }}</td></tr>
        <tr><th>Fine</th><td>{{ number_format($payment->fine, 2) }}</td></tr>
        <tr><th>Discount</th><td>{{ number_format($payment->discount, 2) }}</td></tr>
        <tr><th>Total</th><td>{{ number_format($payment->amount + $payment->fine, 2) }}</td></tr>
        <tr><th>Method</th><td>{{ $payment->method }}</td></tr>
        <tr><th>{{ __('ui.transaction_reference') }}</th><td>{{ $payment->reference ?? '—' }}</td></tr>
        <tr><th>Received By</th><td>{{ $payment->receiver->name ?? 'System' }}</td></tr>
        <tr><th>{{ __('ui.date') }}</th><td>{{ $payment->paid_on->format('d M Y') }}</td></tr>
        <tr><th>{{ __('ui.recorded_at') }}</th><td>{{ $payment->created_at->format('d M Y, h:i A') }}</td></tr>
        </tbody>
    </table>

    @if($template->show_signature_line)
        <div style="margin-top:2.5rem;text-align:right">
            <div style="display:inline-block;border-top:1.5px solid #475569;padding-top:6px;font-size:.85rem;color:#475569;font-weight:600">
                {{ $template->signature_label ?: 'Authorized Signature' }}
            </div>
        </div>
    @endif

    @if($template->footer_note)
        <div style="margin-top:1rem;text-align:center;font-size:.8rem;color:var(--muted)">{{ $template->footer_note }}</div>
    @endif

    <button class="btn no-print" onclick="window.print()">Print</button>
</div>

@if(!($preview ?? false) && ($payment->refunded_amount > 0 || $payment->refundableAmount() > 0))
<div class="no-print card" style="max-width:560px;margin-top:1rem">
    <h3 style="margin-top:0">Refund</h3>

    @if($payment->refunded_amount > 0)
        <p>Refunded so far: <strong>{{ number_format($payment->refunded_amount, 2) }}</strong></p>
    @endif

    @if($payment->isFullyRefunded())
        <p><span class="badge">Fully refunded</span></p>
    @elseif($payment->refundableAmount() > 0)
        <form method="POST" action="{{ route('fees.payments.refund', $payment) }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div>
                <label>{{ __('ui.amount') }}</label><br>
                <input type="number" name="amount" step="0.01" min="0.01" max="{{ $payment->refundableAmount() }}" placeholder="Max: {{ number_format($payment->refundableAmount(), 2) }}" required style="width:140px">
            </div>
            <div>
                <label>{{ __('ui.reason') }}</label><br>
                <input type="text" name="reason" required style="width:220px">
            </div>
            <button class="btn btn-sm" type="submit">Refund</button>
        </form>
    @endif
</div>
@endif
@endsection
