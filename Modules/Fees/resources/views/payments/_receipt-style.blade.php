{{-- The receipt's look (accent colour, font): shared by the single receipt page and the bulk print page. --}}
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
<style>
    @media print{.page-head a,.ui-head,.btn,.sidebar,header,.topbar,.no-print{display:none}}
    .receipt-card{font-family:{{ $fontStack }};max-width:min(100%,36rem);border-top:4px solid {{ $accent }}}
    .receipt-card th{color:{{ $accent }}}
    .receipt-card .brand h2{color:{{ $accent }}}
    .receipt-card table{width:100%}
</style>
