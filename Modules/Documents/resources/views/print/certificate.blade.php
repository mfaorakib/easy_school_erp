@extends('documents::print.layout', ['title' => $template->name])

@php
    $land = ($template->orientation ?? 'landscape') === 'landscape';
    $svc = app(\Modules\Documents\Services\DocumentService::class);
    // Only a template that does not print {{serial_no}} itself gets the serial added as a small footer line,
    // so a school's older / edited templates still carry the number of the paper they are printed on.
    $printsSerial = (bool) preg_match('/\{\{\s*serial_no\s*\}\}/', (string) $template->body);

    /**
     * Size classes from how much is actually printed, so a long letter shrinks to fit its page
     * instead of running onto a second one (one certificate per page, always).
     */
    $textTier = function (string $html) use ($land): string {
        $n = mb_strlen(trim(preg_replace('/\s+/u', ' ', strip_tags($html))));
        $limits = $land ? [470, 680, 900] : [750, 1050, 1350];

        return $n <= $limits[0] ? 't0' : ($n <= $limits[1] ? 't1' : ($n <= $limits[2] ? 't2' : 't3'));
    };

    /** A long (often Bengali) name gets a smaller type size so it stays on one or two lines. */
    $fitHolder = fn (string $html): string => (string) preg_replace_callback(
        '#<span class="holder">(.*?)</span>#us',
        function ($m) {
            $n = mb_strlen(trim(strip_tags($m[1])));

            return '<span class="holder'.($n > 40 ? ' xlong' : ($n > 24 ? ' long' : '')).'">'.$m[1].'</span>';
        },
        $html,
    );
@endphp

@section('print-styles')
    @php
        $accent = $template->accent_color ?: '#b9942f';
        $fontStack = match ($template->font_family ?? 'serif') {
            'sans' => "'Segoe UI',system-ui,sans-serif",
            'elegant' => "'Book Antiqua','Palatino Linotype',Georgia,serif",
            default => "Georgia,'Times New Roman',serif",
        };
        $borderStyle = $template->border_style ?? 'classic';
    @endphp
    @page{ {{ ($forPdf ?? false) ? '' : 'size:A4 '.($land ? 'landscape' : 'portrait').';' }}margin:0}
    .cert{position:relative;background:#fff;margin:24px auto;
          width:{{ $land ? '1040px' : '760px' }};min-height:{{ $land ? '735px' : '1040px' }};
          box-shadow:0 16px 40px -16px rgba(2,6,23,.35);page-break-after:always;overflow:hidden}
    .cert:last-child{page-break-after:auto}
    /* mPDF has no :last-child, so the final item is also marked
       server-side with .is-last -- without it every generated PDF
       ends on a blank page. */
    .cert.is-last{page-break-after:auto}
    .cert .bgimg{position:absolute;inset:0;background-size:cover;background-position:center;opacity:.08}
    @if($borderStyle === 'classic')
    .cert .frame{position:absolute;top:24px;left:24px;right:24px;bottom:24px;border:3px solid {{ $accent }};border-radius:6px;pointer-events:none}
    .cert .frame::before{content:"";position:absolute;inset:7px;border:1px solid {{ $accent }}99;border-radius:4px}
    @elseif($borderStyle === 'simple')
    .cert .frame{position:absolute;top:24px;left:24px;right:24px;bottom:24px;border:2px solid {{ $accent }};border-radius:4px;pointer-events:none}
    @else
    .cert .frame{display:none}
    @endif
    .cert .inner{position:relative;padding:{{ $land ? '60px 90px' : '70px 90px' }};text-align:center;height:100%;display:flex;flex-direction:column}
    .cert .head{margin-bottom:10px}
    .cert .head img{max-height:70px;object-fit:contain;margin-bottom:8px}
    .cert .school{font-size:1.15rem;font-weight:800;letter-spacing:.06em;color:#334155;text-transform:uppercase;overflow-wrap:anywhere}
    .cert h1{font-family:{{ $fontStack }};font-size:2.6rem;color:{{ $accent }};margin:.4rem 0 .2rem;letter-spacing:.04em;line-height:1.2;overflow-wrap:anywhere}
    .cert .rule{width:120px;height:3px;background:linear-gradient(90deg,transparent,{{ $accent }},transparent);margin:.4rem auto 1.2rem}
    .cert .body{font-family:{{ $fontStack }};font-size:1.15rem;line-height:2;color:#1f2937;max-width:{{ $land ? '780px' : '640px' }};margin:0 auto;flex:1;overflow-wrap:anywhere}
    .cert .body.t1{font-size:1.05rem;line-height:1.8}
    .cert .body.t2{font-size:.95rem;line-height:1.65}
    .cert .body.t3{font-size:.85rem;line-height:1.5}
    .cert .body .holder{font-size:1.6rem;font-weight:700;color:#0f172a;display:block;margin:.3rem 0;line-height:1.35;overflow-wrap:anywhere;word-wrap:break-word}
    .cert .body .holder.long{font-size:1.35rem}
    .cert .body .holder.xlong{font-size:1.1rem}
    .cert .body .result{font-weight:700;color:#0f172a;margin:.7rem 0}
    /* serial / reference line at the top of the text: serial (and ref no) left, date right */
    .cert .body table.docref{width:100%;border-collapse:collapse;margin:0 0 .8rem;font-size:.8rem;line-height:1.5}
    .cert .body table.docref td{padding:0;text-align:left;vertical-align:top;color:#475569}
    .cert .body table.docref td.r{text-align:right}
    /* letters read left-aligned, like a letter */
    .cert .body .letter{text-align:left}
    .cert .body table.particulars{width:100%;border-collapse:collapse;margin:1rem 0;font-size:.95em;line-height:1.5}
    .cert .body table.particulars td{padding:.35rem .5rem;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:top}
    .cert .body table.particulars td:first-child{width:38%;color:#475569}
    .cert .signs{width:100%;border-collapse:collapse;margin-top:34px}
    .cert .signs td{width:50%;padding:0 30px;text-align:center;vertical-align:bottom}
    .cert .sign img{height:40px;object-fit:contain;display:block;margin:0 auto 4px}
    .cert .sign .line{border-top:1.5px solid #475569;padding-top:6px;font-size:.85rem;color:#475569;font-weight:600}
    .cert .serialfoot{margin-top:14px;font-size:.78rem;color:#64748b;letter-spacing:.04em}
    /* One certificate per sheet: exactly the sheet's size (1mm short of it, so rounding can never add a blank page). */
    @media print{ .cert{box-shadow:none;margin:0;width:{{ $land ? '297mm' : '210mm' }};height:{{ $land ? '209mm' : '296mm' }};min-height:0} }
@endsection

@section('documents')
@forelse($documents as $doc)
    <div class="cert {{ $loop->last ? 'is-last' : '' }}">
        @if($template->background_image_path)
            <div class="bgimg" style="background-image:url('{{ \Modules\Documents\Services\DocumentService::media($template->background_image_path) }}')"></div>
        @endif
        <div class="frame"></div>
        <div class="inner">
            <div class="head">
                @if($template->header_image_path)
                    <img src="{{ \Modules\Documents\Services\DocumentService::media($template->header_image_path) }}" alt="">
                @endif
                <div class="school">{{ $svc->schoolName() }}</div>
            </div>
            <h1>{{ $template->heading ?: 'Certificate' }}</h1>
            <div class="rule"></div>
            @php $body = \App\Support\RichTextSanitizer::clean($doc['body']); @endphp
            <div class="body {{ $textTier($body) }}">{!! $fitHolder($body) !!}</div>
            <table class="signs"><tr>
                <td><div class="sign">
                    @if($template->signature_left_path)<img src="{{ \Modules\Documents\Services\DocumentService::media($template->signature_left_path) }}" alt="">@endif
                    <div class="line">{{ $template->signature_left_label ?: 'Class Teacher' }}</div>
                </div></td>
                <td><div class="sign">
                    @if($template->signature_right_path)<img src="{{ \Modules\Documents\Services\DocumentService::media($template->signature_right_path) }}" alt="">@endif
                    <div class="line">{{ $template->signature_right_label ?: 'Principal' }}</div>
                </div></td>
            </tr></table>
            @if(! $printsSerial && ! empty($doc['serial']))
                <div class="serialfoot">{{ __('p4.serial_no') }}: {{ $doc['serial'] }}</div>
            @endif
        </div>
    </div>
@empty
    <p style="text-align:center;color:#64748b;padding:40px">{{ __('p4.no_recipients') }}</p>
@endforelse
@endsection
