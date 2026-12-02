@extends('layouts.print-batch')

{{-- Bulk payslips: every payslip goes through the SAME partials as the single payslip page. --}}
@section('batch-styles')
    .two .slip{padding:8px 16px;font-size:.8rem;margin-bottom:0}
    .two .slip th,.two .slip td{font-size:.78rem}
    .two .slip-head td{padding-bottom:6px}
    .two .slip-school{font-size:1.05rem}
    .two .slip-who{margin:4px 0 8px}
    .two .slip-who th,.two .slip-who td{padding:3px 6px}
    .two .slip-lines th,.two .slip-lines td{padding:3px 6px}
    .two .slip-totals{margin-top:8px}
    .two .slip-totals th,.two .slip-totals td{padding:3px 8px}
    .two .slip-sign{margin-top:16px}
    .two .slip-foot{display:none}
@endsection

@section('batch')
@include('payroll::payslips._slip-style')
@php $perPage = $layout === '2' ? 2 : 1; @endphp
@forelse($payslips->chunk($perPage) as $pageRows)
    <div class="page {{ $loop->last ? 'is-last' : '' }}{{ $perPage === 2 ? ' two' : '' }}">
        @foreach($pageRows as $payslip)
            <div class="{{ $perPage === 2 ? 'slot'.($loop->first ? ' is-first' : '') : '' }}">
                @include('payroll::payslips._slip', ['payslip' => $payslip])
            </div>
        @endforeach
    </div>
@empty
    <div class="page-empty">{{ __('p3.no_payslips') }}</div>
@endforelse
@endsection
