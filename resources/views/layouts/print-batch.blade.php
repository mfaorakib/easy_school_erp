{{--
    Standalone page for printing MANY documents at once (fee receipts, payslips, ...), one per page or
    two per A4 page. The same markup is also what BanglaPdf turns into the PDF (`$pdf = true` drops
    the screen-only toolbar and notes).

    Expects (from the controller):
      $title    page title
      $backUrl  where "Back" goes
      $layout   '1' (one per page) | '2' (two per A4 page)
      $form     ['method' => 'GET'|'POST', 'action' => url, 'fields' => [[name, value], ...]]
                — re-submitted by the layout select (reload) and by "Download PDF" (format=pdf), so the
                  same selection comes back; a 300-id tick list therefore travels as a POST, never a URL.
      $notes    list of short messages (skipped / capped) shown above the pages on screen only
      $pdf      true when rendering for the PDF
    Sections: batch-styles (CSS), batch (the .page blocks).
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $pdf = $pdf ?? false;
    $layout = (string) ($layout ?? '1') === '2' ? '2' : '1';
    $notes = $notes ?? [];
    $form = $form ?? ['method' => 'GET', 'action' => url()->current(), 'fields' => []];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('p3.print') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <style>
        @font-face{font-family:'Kalpurush';src:url('{{ asset('fonts/kalpurush.ttf') }}') format('truetype');font-display:block}
        /* margin only: `size:` inside @page makes mPDF (BanglaPdf) emit hundreds of blank pages; BanglaPdf already sets A4. */
        @page{margin:10mm}
        *{box-sizing:border-box}
        :root{--muted:#64748b}
        body{margin:0;background:#e5e7eb;font-family:'Kalpurush','Segoe UI',system-ui,'Noto Sans Bengali','Noto Sans Arabic',sans-serif;color:#0f172a}
        .toolbar{position:sticky;top:0;z-index:10;background:#111827;color:#fff;display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;padding:.7rem 1.2rem;margin:0}
        .toolbar h1{font-size:1rem;margin:0;font-weight:600}
        .toolbar .actions{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}
        .toolbar label{font-size:.85rem;color:#cbd5e1}
        .toolbar select{background:#1f2937;color:#fff;border:1px solid #374151;border-radius:8px;padding:.5rem .6rem;font-size:.9rem;min-height:40px}
        .btn{border:0;border-radius:8px;padding:.5rem 1rem;min-height:40px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:.4rem;font-family:inherit}
        .btn-print{background:linear-gradient(135deg,#4f46e5,#0ea5e9);color:#fff}
        .btn-pdf{background:#047857;color:#fff}
        .btn-back{background:#374151;color:#fff}
        .sheet{max-width:900px;margin:24px auto;padding:0 16px}
        .batch-notes{margin:0 0 14px;display:flex;flex-direction:column;gap:6px}
        .batch-notes div{background:#fff;border:1px solid #e5e7eb;border-inline-start:4px solid #4f46e5;border-radius:8px;padding:.5rem .8rem;font-size:.88rem}
        .batch-notes .is-warn{border-inline-start-color:#d97706;background:#fffbeb}
        .page{background:#fff;padding:10mm;margin:0 0 18px;box-shadow:0 10px 28px -16px rgba(2,6,23,.35);border:1px solid #e5e7eb;page-break-after:always}
        /* mPDF has no :last-child — the last page is also marked server-side, or the PDF ends on a blank sheet. */
        .page.is-last{page-break-after:auto;margin-bottom:0}
        .page-empty{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:2rem;text-align:center;color:#64748b}
        /* two per A4 page: two equal halves with a cut line between them */
        .slot{min-height:128mm;padding:2mm 0}
        .slot.is-first{border-bottom:1px dashed #94a3b8;margin-bottom:3mm}
        @yield('batch-styles')
        @media print{
            body{background:#fff}
            .toolbar,.batch-notes{display:none}
            .sheet{margin:0;max-width:none;padding:0}
            .page{box-shadow:none;border:0;margin:0;padding:0}
        }
    </style>
</head>
<body class="layout-{{ $layout }}">
    @unless($pdf)
        <form class="toolbar" method="{{ strtoupper($form['method']) === 'POST' ? 'POST' : 'GET' }}" action="{{ $form['action'] }}">
            @if(strtoupper($form['method']) === 'POST')@csrf @endif
            @foreach($form['fields'] as [$fieldName, $fieldValue])
                <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
            @endforeach
            <h1>{{ $title ?? __('p3.print') }}</h1>
            <div class="actions">
                @if(!empty($backUrl))<a href="{{ $backUrl }}" class="btn btn-back">{{ $rtl ? '→' : '←' }} {{ __('p3.back') }}</a>@endif
                <label for="batch-layout">{{ __('p3.layout') }}</label>
                <select id="batch-layout" name="layout" onchange="this.form.submit()">
                    <option value="1" @selected($layout === '1')>{{ __('p3.layout_1') }}</option>
                    <option value="2" @selected($layout === '2')>{{ __('p3.layout_2') }}</option>
                </select>
                <button type="button" onclick="window.print()" class="btn btn-print"><i class="fa-solid fa-print" aria-hidden="true"></i> {{ __('p3.print') }}</button>
                <button type="submit" name="format" value="pdf" class="btn btn-pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> {{ __('p3.download_pdf') }}</button>
            </div>
        </form>
    @endunless
    <div class="sheet">
        @unless($pdf)
            @if(! empty($notes))
                <div class="batch-notes">
                    @foreach($notes as $note)
                        <div class="{{ $note['warn'] ?? false ? 'is-warn' : '' }}">{{ $note['text'] }}</div>
                    @endforeach
                </div>
            @endif
        @endunless
        @yield('batch')
    </div>
</body>
</html>
