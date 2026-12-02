{{--
    The shell of the early-warning / family / history print sheets: a screen-only toolbar (Back, Print,
    Download PDF) and the sheet. The toolbar is hidden when printing and left out of the PDF ($forPdf).

    Pages set:  @extends('academiccore::print.layout', ['title' => '...'])
                @section('print-styles') ... @endsection   @section('sheet') ... @endsection
    Optional:   $backUrl, $forPdf (true while rendering the PDF), $pdf (false = no PDF button)
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $forPdf = $forPdf ?? false;
    $showPdf = ! $forPdf && ($pdf ?? true);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('ui.print') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <style>
        @font-face{font-family:'Kalpurush';src:url('{{ asset('fonts/kalpurush.ttf') }}') format('truetype');font-display:block}
        @page{size:A4;margin:10mm}
        *{box-sizing:border-box}
        body{margin:0;background:#e5e7eb;font-family:'Kalpurush','Segoe UI',system-ui,'Noto Sans Bengali','Noto Sans Arabic',sans-serif;color:#0f172a}
        .toolbar{position:sticky;top:0;z-index:10;background:#111827;color:#fff;display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;padding:.7rem 1.2rem}
        .toolbar h1{font-size:1rem;margin:0;font-weight:600}
        .toolbar .actions{display:flex;flex-wrap:wrap;gap:.5rem}
        .btn{border:0;border-radius:8px;padding:.5rem 1rem;min-height:44px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem;font-family:inherit}
        .btn-print{background:linear-gradient(135deg,#4f46e5,#0ea5e9);color:#fff}
        .btn-pdf{background:#0f766e;color:#fff}
        .btn-back{background:#374151;color:#fff}
        .sheet{max-width:1000px;margin:24px auto;padding:0 16px}
        .paper{background:#fff;padding:12mm;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb}
        .head{display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;border-bottom:2px solid #4f46e5;padding-bottom:10px;margin-bottom:14px}
        .head h2{margin:0;font-size:1.3rem}
        .head .sub{color:#64748b;font-size:.85rem}
        .head .r{text-align:end;font-size:.82rem;color:#64748b}
        .notes{margin:0 0 12px;display:flex;flex-direction:column;gap:6px}
        .notes div{background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:.45rem .8rem;font-size:.85rem}
        table.grid{width:100%;border-collapse:collapse;font-size:.85rem}
        table.grid th,table.grid td{border-bottom:1px solid #e5e7eb;padding:.45rem .55rem;text-align:start;vertical-align:top}
        table.grid th{background:#f8fafc;color:#475569;font-size:.72rem;text-transform:uppercase}
        table.grid .num{text-align:end;white-space:nowrap}
        .muted{color:#64748b}
        .pill{display:inline-block;font-size:.7rem;font-weight:700;padding:.1rem .5rem;border-radius:999px;border:1px solid transparent}
        .pill.critical{background:#fee2e2;color:#b91c1c;border-color:#fca5a5}
        .pill.warning{background:#fef3c7;color:#a16207;border-color:#fcd34d}
        .pill.info{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
        @yield('print-styles')
        @media screen{ .paper{overflow-x:auto} }
        @media print{
            body{background:#fff}
            .toolbar,.notes.screen-only{display:none}
            .sheet{margin:0;max-width:none;padding:0}
            .paper{box-shadow:none;border:0;padding:0}
            tr{page-break-inside:avoid}
        }
    </style>
</head>
<body>
    @unless($forPdf)
    <div class="toolbar">
        <h1>{{ $title ?? __('ui.print') }}</h1>
        <div class="actions">
            @if(! empty($backUrl))<a href="{{ $backUrl }}" class="btn btn-back"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> {{ __('ui.back') }}</a>@endif
            <button type="button" onclick="window.print()" class="btn btn-print"><i class="fa-solid fa-print" aria-hidden="true"></i> {{ __('ui.print') }}</button>
            @if($showPdf)
                <a href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}" target="_blank" rel="noopener" class="btn btn-pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> {{ __('ui.download_pdf') }}</a>
            @endif
        </div>
    </div>
    @endunless
    <div class="sheet">
        <div class="paper">
            <div class="head">
                <div>
                    <h2>{{ \App\Support\School::name() }}</h2>
                    <div class="sub">{{ $title ?? '' }}</div>
                    @yield('subject')
                </div>
                <div class="r">{{ __('p10.printed_on', ['date' => now()->translatedFormat('d M Y')]) }}</div>
            </div>
            @yield('sheet')
        </div>
    </div>
</body>
</html>
