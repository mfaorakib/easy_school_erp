@extends('documents::print.layout', ['title' => $template->name])

@php
    // ---- Sheet geometry (mm). Fixed card size + a fixed grid per A4 page => every page holds the same
    // number of cards, a card can never be split by a page break, and front/back are the same size
    // so a pair lines up when cut. 2.5mm of crop-mark margin sits round every card.
    $land = $template->orientation === 'landscape';
    $mark = 2.5;
    $cardW = $land ? 88 : 57;
    $cardH = $land ? 125 : 130;   // the natural height of a full card is 117-123mm; a 3-line Bengali name adds ~12mm
    $cols = $land ? 2 : 3;
    $rowsPerPage = max(1, intdiv(275, (int) ceil($cardH + 2 * $mark)));
    $perPage = $cols * $rowsPerPage;

    // One flat run of cards: each front, immediately followed by its back when the template has one.
    $units = [];
    foreach ($cards as $i => $card) {
        $units[] = ['front', $card];
        if ($template->back_enabled && ! empty($backCards[$i])) {
            $units[] = ['back', $backCards[$i]];
        }
    }
    $pages = array_chunk($units, $perPage);
@endphp

@section('print-styles')
    @php
        $bg = $template->background_color ?: '#4f46e5';
        $tc = $template->text_color ?: '#ffffff';
        // CSS color-mix() is not understood by mPDF: it resolved to an empty
        // colour and the PDF died with a 500 inside mPDF's border painting.
        // Mix the colours here instead, so browser and PDF get the same hex.
        $mixHex = function (string $a, string $b, float $pct): string {
            $rgb = function (string $hex): ?array {
                $hex = ltrim(trim($hex), '#');
                if (strlen($hex) === 3) {
                    $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
                }

                return preg_match('/^[0-9a-f]{6}$/i', $hex)
                    ? [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))]
                    : null;
            };
            $x = $rgb($a);
            $y = $rgb($b);
            if ($x === null || $y === null) {
                return $a;
            }
            $k = $pct / 100;

            return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($x[$i] * $k + $y[$i] * (1 - $k)), [0, 1, 2]));
        };
    @endphp
    /* ---- The sheet: A4 portrait, a fixed grid of fixed-size cards, a crop-mark frame around each.
       Card size and page counts come from the PHP above, so every page holds the same number of
       cards and a card can never straddle a page break. A4 with a 6mm margin leaves 198 x 285mm; the grid
       below stays inside 188 x 275mm, which is also what the PDF engine's default 10mm margins leave. */
    @page{ {{ ($forPdf ?? false) ? '' : 'size:A4 portrait;' }}margin:6mm}
    .page{background:#fff;width:210mm;margin:16px auto;padding:6mm;box-shadow:0 12px 30px -12px rgba(2,6,23,.35);page-break-after:always;overflow:hidden}
    .page.is-last{page-break-after:auto}
    /* A row of slots (floats, not table cells: mPDF drops every class rule inside a table cell, which left the PDF cards unstyled).
       Each slot is the card plus a crop-mark margin: four corner marks, each two hairlines pointing at the card corner. */
    .row{width:{{ $cols * ($cardW + 2 * $mark) }}mm;height:{{ $cardH + 2 * $mark }}mm;margin:0 auto;overflow:hidden}
    .slot{float:left;width:{{ $cardW + 2 * $mark }}mm;height:{{ $cardH + 2 * $mark }}mm}
    .cmrow{width:{{ $cardW + 2 * $mark }}mm;height:{{ $mark }}mm}
    .cm{width:{{ $mark }}mm;height:{{ $mark }}mm}
    .cm.tl{float:left;border-right:.25mm solid #475569;border-bottom:.25mm solid #475569}
    .cm.tr{float:right;border-left:.25mm solid #475569;border-bottom:.25mm solid #475569}
    .cm.bl{float:left;border-right:.25mm solid #475569;border-top:.25mm solid #475569}
    .cm.br{float:right;border-left:.25mm solid #475569;border-top:.25mm solid #475569}
    .cardbox{margin:0 {{ $mark }}mm;width:{{ $cardW }}mm;height:{{ $cardH }}mm}
    .idcard,.idcard-back{width:{{ $cardW }}mm;height:{{ $cardH }}mm;overflow:hidden;page-break-inside:avoid}
    .idcard{background:#fff;border-radius:16px;box-shadow:none;border:1px solid #e5e7eb;position:relative;display:flex;flex-direction:column}
    .idcard .band{background:linear-gradient(135deg,{{ $bg }},{{ $mixHex($bg, '#000000', 60) }});color:{{ $tc }};
                  padding:14px 14px 30px;text-align:center;position:relative}
    .idcard .band .logo{width:34px;height:34px;border-radius:8px;object-fit:cover;background:rgba(255,255,255,.2);margin:0 auto 6px;display:block}
    .idcard .band .school{font-weight:800;font-size:.95rem;letter-spacing:.02em;line-height:1.2}
    .idcard .band .ttl{font-size:.62rem;text-transform:uppercase;letter-spacing:.14em;opacity:.85;margin-top:2px}
    .idcard .photo{width:78px;height:78px;border-radius:50%;object-fit:cover;border:4px solid #fff;background:#e2e8f0;
                   display:block;margin:-34px auto 0;box-shadow:0 4px 12px rgba(2,6,23,.2);position:relative;z-index:2}
    .idcard .photo-ph{display:grid;place-items:center;font-size:1.8rem;color:#94a3b8}
    .idcard .body{padding:8px 16px 14px;text-align:center;flex:1}
    .idcard .nm{font-weight:700;font-size:1.02rem;margin-top:6px}
    .idcard .sub{color:#64748b;font-size:.78rem;margin-bottom:8px}
    .idcard .idno{display:inline-block;background:{{ $mixHex($bg, '#ffffff', 12) }};color:{{ $bg }};
                  font-weight:700;font-size:.72rem;padding:.25rem .7rem;border-radius:999px;margin-bottom:10px}
    .idcard .rows{list-style:none;margin:0;padding:0;text-align:start;font-size:.74rem}
    /* label | value as a real table: the PDF engine (mPDF) has no flexbox and ignores floats on inline elements, so "Roll" and "786" ran together */
    .idcard .rows li{padding:.2rem 0;border-bottom:1px dashed #eef2f7}
    .rows li table.kv{width:100%;border-collapse:collapse}
    .rows li td{padding:0;vertical-align:top}
    .rows li td.k{width:40%;text-align:left}
    .rows li td.v{text-align:right}
    [dir="rtl"] .rows li td.k{text-align:right}
    [dir="rtl"] .rows li td.v{text-align:left}
    .idcard .rows li td{font-size:.74rem}            /* table cells do not inherit the list's size in mPDF */
    .idcard-back .rows li td{font-size:.72rem}
    .idcard .rows li td.k{color:#475569;font-weight:600}
    .idcard .rows li td.v{color:#0f172a}
    .idcard .sign{margin-top:12px;text-align:center}
    .idcard .sign img{height:26px;object-fit:contain;display:block;margin:0 auto 2px}
    .idcard .sign small{font-size:.62rem;color:#64748b;border-top:1px solid #cbd5e1;padding-top:2px;display:inline-block;min-width:90px}
    .idcard .foot{background:{{ $bg }};color:{{ $tc }};text-align:center;font-size:.62rem;padding:.35rem;letter-spacing:.03em}
    @media print{ body{background:#fff} .page{margin:0;padding:0;width:auto;box-shadow:none} }

    @php
        $backBg = $template->back_background_color ?: '#f8fafc';
        $backTc = $template->back_text_color ?: '#0f172a';
    @endphp
    .idcard-back{background:{{ $backBg }};color:{{ $backTc }};border-radius:16px;border:1px solid #e5e7eb;position:relative;display:flex;flex-direction:column}
    .idcard-back .head{padding:12px 14px;text-align:center;border-bottom:1px solid {{ $mixHex($backTc, $backBg, 15) }}}
    .idcard-back .head .school{font-weight:800;font-size:.85rem;letter-spacing:.02em}
    .idcard-back .body{padding:10px 14px;flex:1}
    .idcard-back .rows{list-style:none;margin:0;padding:0;font-size:.72rem}
    .idcard-back .rows li{padding:.22rem 0;border-bottom:1px dashed {{ $mixHex($backTc, $backBg, 15) }}}
    .idcard-back .rows li td.k{opacity:.75;font-weight:600}
    .idcard-back .note{margin-top:10px;font-size:.66rem;line-height:1.4;opacity:.85}
    .idcard-back .foot{background:{{ $bg }};color:{{ $tc }};text-align:center;font-size:.62rem;padding:.35rem;letter-spacing:.03em}
@endsection

@section('documents')
@php
    $svc = app(\Modules\Documents\Services\DocumentService::class);
    $school = $svc->schoolName();
    $media = fn ($path) => \Modules\Documents\Services\DocumentService::media($path);
@endphp
@forelse($pages as $pageNo => $pageUnits)
    <div class="page {{ $loop->last ? 'is-last' : '' }}">
        @foreach(array_chunk($pageUnits, $cols) as $row)
        <div class="row">
            @foreach($row as [$side, $card])
                <div class="slot">
                    <div class="cmrow"><div class="cm tl"></div><div class="cm tr"></div></div>
                    <div class="cardbox">
                        @if($side === 'front')
                            <div class="idcard">
                                <div class="band">
                                    @if($template->logo_path)
                                        <img class="logo" src="{{ $media($template->logo_path) }}" alt="">
                                    @endif
                                    <div class="school">{{ $template->title ?: $school }}</div>
                                    <div class="ttl">Identity Card</div>
                                </div>
                                @if(!empty($card['photo']))
                                    <img class="photo" src="{{ $card['photo'] }}" alt="">
                                @else
                                    <div class="photo photo-ph">{{ \Illuminate\Support\Str::substr($card['name'] ?: '?', 0, 1) }}</div>
                                @endif
                                <div class="body">
                                    <div class="nm">{{ $card['name'] }}</div>
                                    <div class="sub">{{ $card['subtitle'] }}</div>
                                    <div class="idno">{{ $card['id_label'] }}: {{ $card['id_no'] ?: '—' }}</div>
                                    @if(!empty($card['rows']))
                                        <ul class="rows">
                                            @foreach($card['rows'] as [$label, $value])
                                                <li><table class="kv"><tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr></table></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    <div class="sign">
                                        @if($template->signature_path)<img src="{{ $media($template->signature_path) }}" alt="">@endif
                                        <small>{{ $template->signature_label ?: 'Authorised Signature' }}</small>
                                    </div>
                                </div>
                                @if($template->footer_text)<div class="foot">{{ $template->footer_text }}</div>@endif
                            </div>
                        @else
                            {{-- Back side: the same holder, in the slot right after its front, so the pair stays adjacent for cutting and pasting. --}}
                            <div class="idcard-back">
                                <div class="head">
                                    <div class="school">{{ $template->back_title ?: $template->title ?: $school }}</div>
                                </div>
                                <div class="body">
                                    @if(!empty($card['rows']))
                                        <ul class="rows">
                                            @foreach($card['rows'] as [$label, $value])
                                                <li><table class="kv"><tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr></table></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if($template->back_note)
                                        <div class="note">{{ $template->back_note }}</div>
                                    @endif
                                </div>
                                @if($template->back_footer_text)<div class="foot">{{ $template->back_footer_text }}</div>@endif
                            </div>
                        @endif
                    </div>
                    <div class="cmrow"><div class="cm bl"></div><div class="cm br"></div></div>
                </div>
            @endforeach
        </div>
        @endforeach
    </div>
@empty
    <p style="text-align:center;color:#64748b;padding:40px">No holders selected.</p>
@endforelse
@endsection
