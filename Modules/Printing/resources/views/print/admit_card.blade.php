@extends('printing::print.layout', ['title' => __('p1.admit_cards').' — '.$exam->name])

{{--
    Exam admit cards, one or two to an A4 page.

    Laid out with tables (not flexbox/grid) and no :last-child, because the same markup is turned
    into a PDF by mPDF, which supports neither: the last page carries .is-last instead.
    Needs: $exam, $session, $school (name/address/logo), $sheets (list of lists of cards).
--}}
@php
    $rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $examTitle = $exam->name.($exam->type?->name ? ' — '.$exam->type->name : '');
@endphp

@section('print-styles')
    @page{size:A4;margin:8mm}
    .ac-page{page-break-after:always}
    .ac-page.is-last{page-break-after:auto}
    @media screen{
        .ac-page{width:194mm;margin:0 auto 18px;padding:8mm;background:#fff;border:1px solid #e5e7eb;box-shadow:0 14px 36px -18px rgba(2,6,23,.35)}
    }
    .ac{border:1.4pt solid #3730a3;padding:3mm 4mm;page-break-inside:avoid;font-size:8.5pt;line-height:1.3;color:#0f172a;background:#fff}
    .ac-cut{border-top:1px dashed #94a3b8;margin:4mm 0}

    table.hd{width:100%;border-collapse:collapse}
    /* mPDF does not hand a div's font-size down into a table, so every table sets its own */
    table.hd td{padding:0;vertical-align:middle;text-align:center;font-size:8.5pt}
    table.hd td.lg{width:16mm}
    table.hd img{width:13mm;height:13mm}
    .ac .sn{font-size:13pt;font-weight:bold;color:#1e293b}
    .ac .sa{font-size:7.5pt;color:#475569}
    .ac .ttl{text-align:center;background:#3730a3;color:#fff;font-weight:bold;font-size:10pt;padding:1mm 2mm;margin:2mm 0 0}
    .ac .ses{text-align:center;color:#3730a3;font-weight:bold;font-size:8.5pt;margin:1mm 0 2mm}

    table.who{width:100%;border-collapse:collapse;margin-bottom:2mm}
    table.who td.ph{width:25mm;vertical-align:top;padding:0}
    table.who td.inf{vertical-align:top;padding:0;font-size:8.5pt}
    .ac .pimg{width:22mm;border:1px solid #94a3b8}
    table.av{width:22mm;border-collapse:collapse}
    table.av td{height:26mm;padding:0;text-align:center;vertical-align:middle;font-size:22pt;font-weight:bold;color:#3730a3;background:#c7d2fe}
    table.kv{width:100%;border-collapse:collapse}
    table.kv th,table.kv td{padding:.7mm 1.5mm;border:1px solid #cbd5e1;text-align:{{ $start }};vertical-align:middle;word-wrap:break-word;overflow-wrap:anywhere}
    table.kv th{width:19%;background:#eef2ff;color:#3730a3;font-size:7.5pt}
    table.kv td{width:31%;font-weight:bold;font-size:8.5pt}
    table.kv td.nm{font-size:10.5pt}
    table.kv td.nm.long{font-size:9pt}
    table.kv td.nm.xlong{font-size:8pt}
    table.kv td.seat{background:#fef9c3;font-size:9.5pt}

    table.sch{width:100%;border-collapse:collapse}
    table.sch th,table.sch td{font-size:8.5pt;border:1px solid #94a3b8;padding:.5mm 1.2mm;text-align:center;vertical-align:middle;word-wrap:break-word;overflow-wrap:anywhere}
    table.sch th{background:#3730a3;color:#fff;font-size:7.5pt}
    table.sch td.s,table.sch th.s{text-align:{{ $start }}}
    table.sch td.s{font-weight:bold}
    table.sch tr.prac td{background:#f8fafc;color:#475569}

    .ac .ins{margin-top:2mm;border:1px solid #cbd5e1;padding:1mm 2mm;font-size:7.5pt;line-height:1.35}
    .ac .ins .t{font-weight:bold;color:#3730a3;font-size:8pt}
    table.sg{width:100%;border-collapse:collapse;margin-top:1mm}
    table.sg td{width:50%;font-size:8.5pt;padding:6mm 10mm 0;text-align:center;vertical-align:bottom}
    table.sg .ln{border-top:1px solid #475569;padding-top:.8mm;font-size:8pt;color:#475569}

    /* one card to a page: the same card, set larger */
    .ac-page.one .ac{font-size:11pt;padding:6mm 8mm}
    .ac-page.one .sn{font-size:20pt}
    .ac-page.one .sa{font-size:9.5pt}
    .ac-page.one table.hd td.lg{width:24mm}
    .ac-page.one table.hd img{width:20mm;height:20mm}
    .ac-page.one .ttl{font-size:14pt;padding:2mm}
    .ac-page.one .ses{font-size:11pt;margin:2mm 0 4mm}
    .ac-page.one table.who td.ph{width:38mm}
    .ac-page.one .pimg{width:32mm}
    .ac-page.one table.av{width:32mm}
    .ac-page.one table.av td{height:38mm;font-size:30pt}
    .ac-page.one table.kv th{font-size:9pt}
    .ac-page.one table.kv td{padding:1.4mm 2mm;font-size:11pt}
    .ac-page.one table.hd td,.ac-page.one table.who td.inf,.ac-page.one table.sch td,.ac-page.one table.sg td{font-size:11pt}
    .ac-page.one table.kv th{padding:1.4mm 2mm}
    .ac-page.one table.kv td.nm{font-size:14pt}
    .ac-page.one table.kv td.nm.long{font-size:12pt}
    .ac-page.one table.kv td.nm.xlong{font-size:10pt}
    .ac-page.one table.kv td.seat{font-size:12pt}
    .ac-page.one table.sch th{font-size:9pt}
    .ac-page.one table.sch th,.ac-page.one table.sch td{padding:1.4mm 2mm}
    .ac-page.one .ins{font-size:9.5pt;padding:2mm 3mm;margin-top:5mm}
    .ac-page.one .ins .t{font-size:10.5pt}
    .ac-page.one table.sg td{padding-top:20mm}
    .ac-page.one table.sg .ln{font-size:10pt}

    @media print{ .ac-page{box-shadow:none;border:0;margin:0;padding:0;width:auto} }
@endsection

@section('documents')
@foreach($sheets as $sheet)
    <div class="ac-page {{ count($sheet) === 1 && ($perSheet ?? 2) === 1 ? 'one' : '' }} {{ $loop->last ? 'is-last' : '' }}">
        @foreach($sheet as $card)
            @php
                $len = mb_strlen($card['name']);
                $nameClass = $len > 42 ? 'xlong' : ($len > 26 ? 'long' : '');
            @endphp
            @if(! $loop->first)<div class="ac-cut"></div>@endif
            <div class="ac">
                <table class="hd">
                    <tr>
                        <td class="lg">@if($school['logo'])<img src="{{ $school['logo'] }}" alt="">@endif</td>
                        <td>
                            <div class="sn">{{ $school['name'] }}</div>
                            @if($school['address'])<div class="sa">{{ $school['address'] }}</div>@endif
                        </td>
                        <td class="lg"></td>
                    </tr>
                </table>

                <div class="ttl">{{ __('p1.admit_card') }}</div>
                <div class="ses">{{ $examTitle }}@if($session) &nbsp;·&nbsp; {{ __('p1.session') }}: {{ $session }}@endif</div>

                <table class="who">
                    <tr>
                        <td class="ph">
                            @if($card['photo'])
                                <img class="pimg" src="{{ $card['photo'] }}" alt="">
                            @else
                                <table class="av"><tr><td>{{ $card['initial'] }}</td></tr></table>
                            @endif
                        </td>
                        <td class="inf">
                            <table class="kv">
                                <tr><th>{{ __('ui.name') }}</th><td class="nm {{ $nameClass }}" colspan="3">{{ $card['name'] }}</td></tr>
                                <tr>
                                    <th>{{ __('p1.class_section') }}</th><td>{{ $card['class'] }} / {{ $card['section'] }}</td>
                                    <th>{{ __('a6.roll') }}</th><td>{{ filled($card['roll']) ? $card['roll'] : '—' }}</td>
                                </tr>
                                <tr>
                                    <th>{{ __('a6.admission') }}</th><td>{{ filled($card['admission_no']) ? $card['admission_no'] : '—' }}</td>
                                    <th>{{ __('p1.father_guardian') }}</th><td>{{ filled($card['guardian']) ? $card['guardian'] : '—' }}</td>
                                </tr>
                                @if($card['seat'])
                                    <tr>
                                        <th>{{ __('p1.exam_seat') }}</th>
                                        <td class="seat" colspan="3">
                                            {{ __('ui.room') }}: {{ filled($card['seat']['room']) ? $card['seat']['room'] : '—' }}
                                            &nbsp;·&nbsp; {{ __('ui.bench') }}: {{ $card['seat']['bench'] }}
                                            &nbsp;·&nbsp; {{ __('ui.seat') }}: {{ $card['seat']['seat'] }}
                                        </td>
                                    </tr>
                                @endif
                            </table>
                        </td>
                    </tr>
                </table>

                <table class="sch">
                    <thead>
                        <tr>
                            <th style="width:6%">#</th>
                            <th class="s">{{ __('ui.subject') }}</th>
                            <th>{{ __('ui.date') }}</th>
                            <th>{{ __('ui.day') }}</th>
                            <th>{{ __('ui.time') }}</th>
                            @if($card['has_room'])<th>{{ __('ui.room') }}</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($card['schedule'] as $row)
                        <tr class="{{ $row['practical'] ? 'prac' : '' }}">
                            <td>{{ $loop->iteration }}</td>
                            <td class="s">{{ $row['subject'] }}</td>
                            <td>{{ $row['date'] }}</td>
                            <td>{{ $row['day'] }}</td>
                            <td>{{ $row['time'] }}</td>
                            @if($card['has_room'])<td>{{ $row['room'] ?: '—' }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                <div class="ins">
                    <div class="t">{{ __('p1.instructions') }}</div>
                    @foreach(range(1, 4) as $n)
                        <div>{{ $n }}. {{ __('p1.instruction_'.$n) }}</div>
                    @endforeach
                </div>

                <table class="sg">
                    <tr>
                        <td><div class="ln">{{ __('ui.class_teacher') }}</div></td>
                        <td><div class="ln">{{ __('ui.principal') }}</div></td>
                    </tr>
                </table>
            </div>
        @endforeach
    </div>
@endforeach
@endsection
