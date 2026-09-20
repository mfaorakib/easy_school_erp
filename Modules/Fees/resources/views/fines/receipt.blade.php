@extends('layouts.admin')
@section('title', 'Fine Receipt')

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
    <h1>Fine Receipt — {{ $fine->receipt_no }}</h1>
    <a class="btn btn-ghost" href="{{ route('fees.fines.index') }}">{{ __('ui.back') }}</a>
</div>

<div class="card receipt-card" style="max-width:560px;border-top:4px solid {{ $accent }}">
    <div class="brand" style="text-align:center;margin-bottom:1rem">
        @if($template->logo_path)
            <img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="" style="max-height:60px;object-fit:contain;margin-bottom:6px">
        @endif
        <h2 style="margin:0">{{ \Modules\Builder\Models\SiteSetting::current()->site_name }}</h2>
        <div style="color:var(--muted)">Fine Receipt</div>
    </div>
    <table>
        <tbody>
        <tr><th>Receipt No</th><td>{{ $fine->receipt_no }}</td></tr>
        <tr><th>{{ __('ui.name') }}</th><td>{{ $fine->studentLabel() }}</td></tr>
        <tr><th>Reason</th><td>{{ $fine->reason }}</td></tr>
        <tr><th>{{ __('ui.amount') }}</th><td>{{ number_format($fine->amount, 2) }}</td></tr>
        <tr><th>Fine Date</th><td>{{ $fine->fine_date->format('d M Y') }}</td></tr>
        <tr><th>Collected On</th><td>{{ $fine->collected_at?->format('d M Y, h:i A') ?? '—' }}</td></tr>
        <tr><th>Imposed By</th><td>{{ optional($fine->imposedBy)->name ?? '—' }}</td></tr>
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
@endsection
