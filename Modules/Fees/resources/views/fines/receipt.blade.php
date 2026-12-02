@extends('layouts.admin')
@section('title', __('a4.fine_receipt'))

@php
    $template   = $template ?? \Modules\Fees\Models\FeeReceiptTemplate::current();
    // Always a plain hex value (it is printed straight into the CSS below) — QA RC-1.
    $accent     = $template->accent();
    $fontStack  = match ($template->font_family ?? 'sans') {
        'serif'   => "Georgia,'Times New Roman',serif",
        'elegant' => "'Book Antiqua','Palatino Linotype',Georgia,serif",
        default   => "'Segoe UI',system-ui,sans-serif",
    };
@endphp

@section('content')
<style>
    @media print{.page-head a,.btn,.sidebar,header,.topbar,.no-print{display:none}}
    .receipt-card{font-family:{{ $fontStack }};max-width:min(100%,36rem)}
    .receipt-card table{width:100%}
    .receipt-card th{color:{{ $accent }}}
    .receipt-card .brand h2{color:{{ $accent }}}
</style>

<div class="no-print">
    <x-ui.page-head :title="__('a4.fine_receipt').' — '.$fine->receipt_no" :back="route('fees.fines.index')">
        <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a4.print') }}</button>
    </x-ui.page-head>
</div>

<div class="card receipt-card" style="border-top:4px solid {{ $accent }}">
    <div class="brand" style="text-align:center;margin-bottom:1rem">
        @if($template->logo_path)
            <img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="" style="max-height:60px;object-fit:contain;margin-bottom:6px">
        @endif
        <h2 style="margin:0">{{ \App\Support\School::name() }}</h2>
        <div style="color:var(--muted)">{{ __('a4.fine_receipt') }}</div>
    </div>
    <table>
        <tbody>
        <tr><th>Receipt No</th><td>{{ $fine->receipt_no }}</td></tr>
        <tr><th>{{ __('ui.name') }}</th><td>{{ $fine->studentLabel() }}</td></tr>
        <tr><th>Reason</th><td>{{ $fine->reason }}</td></tr>
        @if($fine->reference_name)<tr><th>{{ __('p12.reference_short') }}</th><td>{{ $fine->reference_name }}</td></tr>@endif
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

</div>
@endsection
