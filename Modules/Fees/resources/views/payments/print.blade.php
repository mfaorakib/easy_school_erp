@extends('layouts.print-batch')

{{-- Bulk fee receipts: every receipt goes through the SAME partials as the single receipt page. --}}
@section('batch-styles')
    .page .receipt-card{max-width:150mm;margin:0 auto;padding:1.1rem 1.3rem;background:#fff;border-left:1px solid #e5e7eb;border-right:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb}
    .receipt-card table{border-collapse:collapse}
    .receipt-card th,.receipt-card td{padding:.35rem .5rem;border-bottom:1px solid #eef2f7;font-size:.9rem;vertical-align:top}
    .receipt-card th{text-align:left;width:38%;font-weight:bold}
    [dir="rtl"] .receipt-card th{text-align:right}
    .receipt-card .receipt-sub,.receipt-card .receipt-foot{color:#64748b}
    .two .receipt-card{padding:.7rem 1.1rem}
    .two .receipt-card th,.two .receipt-card td{padding:.18rem .4rem;font-size:.8rem}
    .two .receipt-card .brand{margin-bottom:.5rem !important}
    .two .receipt-card .brand h2{font-size:1.1rem}
    .two .receipt-card .receipt-sign{margin-top:1rem !important}
    .two .receipt-card .receipt-foot{margin-top:.5rem !important}
@endsection

@section('batch')
@include('fees::payments._receipt-style', ['template' => $template])
@php $perPage = $layout === '2' ? 2 : 1; @endphp
@forelse($payments->chunk($perPage) as $pageRows)
    <div class="page {{ $loop->last ? 'is-last' : '' }}{{ $perPage === 2 ? ' two' : '' }}">
        @foreach($pageRows as $payment)
            <div class="{{ $perPage === 2 ? 'slot'.($loop->first ? ' is-first' : '') : '' }}">
                @include('fees::payments._receipt', ['payment' => $payment, 'template' => $template])
            </div>
        @endforeach
    </div>
@empty
    <div class="page-empty">{{ __('p3.no_receipts') }}</div>
@endforelse
@endsection
