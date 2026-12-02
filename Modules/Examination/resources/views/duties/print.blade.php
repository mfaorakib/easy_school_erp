{{--
    Shell of the printable duty papers (the exam roster and a teacher's duty slip). Plain HTML + tables so the same
    markup is also what BanglaPdf turns into the PDF ($pdf = true drops the screen-only toolbar).
    Expects $title, $backUrl, $pdf. Section: sheet.
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $pdf = $pdf ?? false;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('p8.duty_roster') }}</title>
    <style>
        @page{size:A4;margin:10mm}
        *{box-sizing:border-box}
        body{margin:0;background:#e5e7eb;font-family:'Segoe UI',system-ui,'Noto Sans Bengali','Noto Sans Arabic',sans-serif;color:#0f172a;font-size:13px}
        .toolbar{background:#111827;color:#fff;padding:.7rem 1.2rem;display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between}
        .toolbar h1{font-size:1rem;margin:0;font-weight:600}
        .toolbar a,.toolbar button{border:0;border-radius:8px;padding:.5rem 1rem;min-height:40px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;color:#fff;background:#374151;display:inline-block;font-family:inherit}
        .toolbar .go{background:#4f46e5}.toolbar .pdf{background:#047857}
        .sheet{max-width:900px;margin:20px auto;padding:0 16px}
        .page{background:#fff;padding:10mm;border:1px solid #e5e7eb}
        h2.school{margin:0;font-size:1.25rem;text-align:center}
        .sub{text-align:center;margin:.15rem 0 .8rem;color:#475569}
        h3.day{margin:1rem 0 .3rem;font-size:1rem;border-bottom:2px solid #0f172a;padding-bottom:.15rem}
        table.grid{width:100%;border-collapse:collapse;margin-bottom:.4rem}
        table.grid th,table.grid td{border:1px solid #94a3b8;padding:4px 6px;text-align:start;vertical-align:top}
        table.grid th{background:#f1f5f9;font-weight:600}
        table.grid td.n,table.grid th.n{width:2.2rem;text-align:center}
        .muted{color:#64748b;font-size:.85em}
        .sign{margin-top:2.2rem;width:100%}
        .sign td{width:33%;padding-top:1.6rem;border-top:1px solid #0f172a;text-align:center;font-size:.85rem}
        .sign td.gap{border:0;width:2%}
        .empty{padding:2rem;text-align:center;color:#64748b}
        @media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;max-width:none;padding:0}.page{border:0;padding:0}}
    </style>
</head>
<body>
    @unless($pdf)
        <div class="toolbar">
            <h1>{{ $title }}</h1>
            <div>
                @if(!empty($backUrl))<a href="{{ $backUrl }}">{{ $rtl ? '→' : '←' }} {{ __('ui.back') }}</a>@endif
                <button type="button" class="go" onclick="window.print()">{{ __('ui.print') }}</button>
                <a class="pdf" href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}">{{ __('p8.download_pdf') }}</a>
            </div>
        </div>
    @endunless
    <div class="sheet">
        <div class="page">
            <h2 class="school">{{ \App\Support\School::name() }}</h2>
            @yield('sheet')
            <table class="sign"><tr>
                <td>{{ __('p8.sign_controller') }}</td><td class="gap"></td>
                <td>{{ __('p8.sign_head') }}</td><td class="gap"></td>
                <td>{{ __('p8.sign_principal') }}</td>
            </tr></table>
            <p class="muted" style="margin-top:.8rem">{{ __('p8.printed_on', ['date' => now()->format('d M Y H:i')]) }}</p>
        </div>
    </div>
</body>
</html>
