@extends('documents::print.layout', ['title' => $template->name])

@section('print-styles')
    @php
        $bg = $template->background_color ?: '#4f46e5';
        $tc = $template->text_color ?: '#ffffff';
        $land = $template->orientation === 'landscape';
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
    .cards{display:flex;flex-wrap:wrap;gap:18px;justify-content:center;padding:24px 0}
    .idcard{width:{{ $land ? '340px' : '215px' }};background:#fff;border-radius:16px;overflow:hidden;
            box-shadow:0 12px 30px -12px rgba(2,6,23,.35);border:1px solid #e5e7eb;page-break-inside:avoid;position:relative}
    .idcard .band{background:linear-gradient(135deg,{{ $bg }},{{ $mixHex($bg, '#000000', 60) }});color:{{ $tc }};
                  padding:14px 14px 30px;text-align:center;position:relative}
    .idcard .band .logo{width:34px;height:34px;border-radius:8px;object-fit:cover;background:rgba(255,255,255,.2);margin:0 auto 6px;display:block}
    .idcard .band .school{font-weight:800;font-size:.95rem;letter-spacing:.02em;line-height:1.2}
    .idcard .band .ttl{font-size:.62rem;text-transform:uppercase;letter-spacing:.14em;opacity:.85;margin-top:2px}
    .idcard .photo{width:78px;height:78px;border-radius:50%;object-fit:cover;border:4px solid #fff;background:#e2e8f0;
                   display:block;margin:-34px auto 0;box-shadow:0 4px 12px rgba(2,6,23,.2);position:relative;z-index:2}
    .idcard .photo-ph{display:grid;place-items:center;font-size:1.8rem;color:#94a3b8}
    .idcard .body{padding:8px 16px 14px;text-align:center}
    .idcard .nm{font-weight:700;font-size:1.02rem;margin-top:6px}
    .idcard .sub{color:#64748b;font-size:.78rem;margin-bottom:8px}
    .idcard .idno{display:inline-block;background:{{ $mixHex($bg, '#ffffff', 12) }};color:{{ $bg }};
                  font-weight:700;font-size:.72rem;padding:.25rem .7rem;border-radius:999px;margin-bottom:10px}
    .idcard .rows{list-style:none;margin:0;padding:0;text-align:start;font-size:.74rem}
    .idcard .rows li{display:flex;justify-content:space-between;gap:8px;padding:.2rem 0;border-bottom:1px dashed #eef2f7}
    .idcard .rows li b{color:#475569;font-weight:600}
    .idcard .rows li span{color:#0f172a;text-align:end}
    .idcard .sign{margin-top:12px;text-align:center}
    .idcard .sign img{height:26px;object-fit:contain;display:block;margin:0 auto 2px}
    .idcard .sign small{font-size:.62rem;color:#64748b;border-top:1px solid #cbd5e1;padding-top:2px;display:inline-block;min-width:90px}
    .idcard .foot{background:{{ $bg }};color:{{ $tc }};text-align:center;font-size:.62rem;padding:.35rem;letter-spacing:.03em}
    @media print{ .idcard{box-shadow:none} }

    @php
        $backBg = $template->back_background_color ?: '#f8fafc';
        $backTc = $template->back_text_color ?: '#0f172a';
    @endphp
    .idcard-back{width:{{ $land ? '340px' : '215px' }};background:{{ $backBg }};color:{{ $backTc }};border-radius:16px;overflow:hidden;
                 box-shadow:0 12px 30px -12px rgba(2,6,23,.35);border:1px solid #e5e7eb;page-break-inside:avoid;
                 display:flex;flex-direction:column}
    .idcard-back .head{padding:12px 14px;text-align:center;border-bottom:1px solid {{ $mixHex($backTc, $backBg, 15) }}}
    .idcard-back .head .school{font-weight:800;font-size:.85rem;letter-spacing:.02em}
    .idcard-back .body{padding:10px 14px;flex:1}
    .idcard-back .rows{list-style:none;margin:0;padding:0;font-size:.72rem}
    .idcard-back .rows li{display:flex;justify-content:space-between;gap:8px;padding:.22rem 0;border-bottom:1px dashed {{ $mixHex($backTc, $backBg, 15) }}}
    .idcard-back .rows li b{opacity:.75;font-weight:600}
    .idcard-back .rows li span{text-align:end}
    .idcard-back .note{margin-top:10px;font-size:.66rem;line-height:1.4;opacity:.85}
    .idcard-back .foot{background:{{ $bg }};color:{{ $tc }};text-align:center;font-size:.62rem;padding:.35rem;letter-spacing:.03em}
@endsection

@section('documents')
@php $school = app(\Modules\Documents\Services\DocumentService::class)->schoolName(); @endphp
<div class="cards">
    @forelse($cards as $i => $card)
        <div class="idcard">
            <div class="band">
                @if($template->logo_path)
                    <img class="logo" src="{{ \Modules\Documents\Services\DocumentService::media($template->logo_path) }}" alt="">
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
                            <li><b>{{ $label }}</b><span>{{ $value }}</span></li>
                        @endforeach
                    </ul>
                @endif
                <div class="sign">
                    @if($template->signature_path)<img src="{{ \Modules\Documents\Services\DocumentService::media($template->signature_path) }}" alt="">@endif
                    <small>{{ $template->signature_label ?: 'Authorised Signature' }}</small>
                </div>
            </div>
            @if($template->footer_text)<div class="foot">{{ $template->footer_text }}</div>@endif
        </div>

        {{-- Back side: same holder, same slot in $backCards — rendered
             immediately after its front so the pair stays adjacent for
             manual cut-and-align printing (no separate "all backs" pass). --}}
        @if($template->back_enabled && !empty($backCards[$i]))
            @php $back = $backCards[$i]; @endphp
            <div class="idcard-back">
                <div class="head">
                    <div class="school">{{ $template->back_title ?: $template->title ?: $school }}</div>
                </div>
                <div class="body">
                    @if(!empty($back['rows']))
                        <ul class="rows">
                            @foreach($back['rows'] as [$label, $value])
                                <li><b>{{ $label }}</b><span>{{ $value }}</span></li>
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
    @empty
        <p style="text-align:center;color:#64748b;padding:40px">No holders selected.</p>
    @endforelse
</div>
@endsection
