{{--
    Shell of the list-style Printing documents (student list, attendance register, routines,
    due notices, staff directory; lang group `p2`).

    A screen-only toolbar (Back, Print, Download PDF) above A4 "pages". The toolbar is hidden when
    printing and left out of the PDF ($pdf = true). The same markup feeds the browser and mPDF, so
    it sticks to what mPDF can lay out: tables rather than flex/grid, no :last-child (the last page
    carries .is-last instead), explicit page breaks.

    Views:  @extends('printing::sheets.layout', ['landscape' => true])
            @section('sheet-styles') ... @endsection     @section('sheet') ... @endsection
    Needs:  $title, $pdf, and for the toolbar $backUrl, $pdfUrl, $repost (see RendersSheet).
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $pdf = $pdf ?? false;
    $landscape = $landscape ?? false;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('p2.print') }}</title>
    @unless($pdf)<link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">@endunless
    <style>
        /* Self-hosted so Bangla conjuncts shape correctly in the browser even where no Bangla font is installed. */
        @font-face{font-family:'Kalpurush';src:url('{{ asset('fonts/kalpurush.ttf') }}') format('truetype');font-display:block}
        {{-- Browser printing only: mPDF reads `size:` here as a custom page size and tears the file into hundreds of pages
             (BanglaPdf already sets A4 + orientation for the PDF). --}}
        @unless($pdf)@page{size:A4 {{ $landscape ? 'landscape' : 'portrait' }};margin:9mm}@endunless
        *{box-sizing:border-box}
        body{margin:0;background:#e5e7eb;font-family:'Kalpurush','Segoe UI',system-ui,'Noto Sans Bengali','Noto Sans Arabic',sans-serif;color:#0f172a;font-size:10pt}

        .toolbar{position:sticky;top:0;z-index:10;background:#111827;color:#fff;display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;padding:.7rem 1.2rem}
        .toolbar h1{font-size:1rem;margin:0;font-weight:600}
        .toolbar .actions{display:flex;flex-wrap:wrap;gap:.5rem}
        .toolbar form{margin:0;display:inline-flex}
        .tb-btn{border:0;border-radius:8px;padding:.5rem 1rem;min-height:44px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem;font-family:inherit;color:#fff}
        .tb-print{background:linear-gradient(135deg,#4f46e5,#0ea5e9)}
        .tb-pdf{background:#0f766e}
        .tb-back{background:#374151}

        /* A page of paper. Sizes live in @media screen so mPDF (which ignores screen rules) flows it onto real pages. */
        .page{background:#fff;color:#0f172a;page-break-after:always}
        .page.is-last{page-break-after:auto}
        @media screen{
            .sheet{padding:16px;overflow-x:auto}
            .page{width:{{ $landscape ? '297mm' : '210mm' }};max-width:none;margin:0 auto 18px;padding:10mm;border:1px solid #e5e7eb;box-shadow:0 14px 36px -18px rgba(2,6,23,.35)}
        }

        /* shared document header */
        .hd{text-align:center;margin-bottom:8px}
        .hd .school{font-size:15pt;font-weight:bold}
        .hd .doc{font-size:11.5pt;font-weight:bold;color:#3730a3;margin-top:2px}
        .hd .sub{font-size:9.5pt;color:#475569;margin-top:2px}
        .note{font-size:8.5pt;color:#92400e;background:#fffbeb;border:1px solid #fcd34d;padding:3px 6px;margin:6px 0}
        .empty{padding:30px 10px;text-align:center;color:#64748b;font-size:11pt}

        /* shared grid table */
        table.grid{width:100%;border-collapse:collapse}
        .grid th,.grid td{border:1px solid #94a3b8;padding:2px 4px;vertical-align:middle;word-wrap:break-word;overflow-wrap:anywhere;overflow:wrap}
        .grid th{background:#eef2ff;color:#312e81;font-size:8.5pt;font-weight:bold}
        .grid td.c,.grid th.c{text-align:center}
        /* mPDF does not know text-align:start/end, so the side is spelled out per direction. */
        .sheet td.n,.sheet th.n,.sheet td.t-end,.sheet th.t-end{text-align:{{ $rtl ? 'left' : 'right' }}}
        .sheet td.t-start,.sheet th.t-start{text-align:{{ $rtl ? 'right' : 'left' }}}

        /* signature lines: a gap row, then cells whose top border is the line */
        table.sign{width:100%;margin-top:6px;border-collapse:collapse}
        .sign td.gap{height:14mm}
        .sign td.sp{width:8%}
        .sign td.sg{border-top:1px solid #475569;text-align:center;padding-top:2px;font-size:9pt;color:#334155}

        @yield('sheet-styles')

        @media print{
            body{background:#fff}
            .toolbar{display:none}
            .sheet{padding:0;overflow:visible}
            .page{width:auto;margin:0;padding:0;border:0;box-shadow:none}
        }
    </style>
</head>
<body>
    @unless($pdf)
    <div class="toolbar">
        <h1>{{ $title ?? __('p2.print') }}</h1>
        <div class="actions">
            @if(!empty($backUrl))<a href="{{ $backUrl }}" class="tb-btn tb-back"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> {{ __('p2.back') }}</a>@endif
            <button type="button" onclick="window.print()" class="tb-btn tb-print"><i class="fa-solid fa-print" aria-hidden="true"></i> {{ __('p2.print') }}</button>
            @if(!empty($pdfUrl))
                {{-- The page came from a POST (class, section, ticks...), so the file is made by posting the same request again. --}}
                <form method="POST" action="{{ $pdfUrl }}" target="_blank">
                    @csrf
                    @foreach(($repost ?? []) as [$fieldName, $fieldValue])
                        <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                    @endforeach
                    <button type="submit" class="tb-btn tb-pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> {{ __('p2.download_pdf') }}</button>
                </form>
            @endif
        </div>
    </div>
    @endunless
    <div class="sheet">
        @yield('sheet')
    </div>
</body>
</html>
