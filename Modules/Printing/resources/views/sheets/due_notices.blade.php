@extends('printing::sheets.layout', ['landscape' => false])

@section('sheet-styles')
    .notice{padding:3mm 4mm;font-size:9.5pt}
    .notice.t1{border:1px solid #94a3b8;padding:8mm 10mm;font-size:11pt}
    .notice.t3{height:87mm;overflow:hidden;border-bottom:1px dashed #64748b;font-size:8.5pt}
    .notice table{width:100%;border-collapse:collapse}
    .nh td{vertical-align:top}
    .nh .school{font-size:13pt;font-weight:bold}
    .t3 .nh .school{font-size:11.5pt}
    .nh .ttl{color:#b91c1c;font-weight:bold;font-size:10.5pt}
    .nh .r{color:#475569;font-size:9pt}
    .ni{margin-top:4px;border-top:1px solid #cbd5e1;border-bottom:1px solid #cbd5e1}
    .ni td{padding:2px 4px;font-size:9pt;width:25%;vertical-align:top}
    .ni .k{color:#64748b}
    .msg{margin:6px 0;line-height:1.35}
    .t1 .msg{margin:12px 0;line-height:1.6}
    .items th,.items td{font-size:8.5pt;padding:1px 4px}
    .t1 .items th,.t1 .items td{font-size:10pt;padding:3px 6px}
    .items tr.tot td{background:#fef2f2;color:#7f1d1d}
    .nf{margin-top:4px}
    .nf td{vertical-align:bottom;font-size:9pt}
    .nf td.gap{height:9mm}
    .t1 .nf td.gap{height:18mm}
    .nf td.sg{border-top:1px solid #475569;text-align:center;padding-top:2px;font-size:8.5pt;color:#334155}
@endsection

@section('sheet')
@php
    $cur = (string) (app(\Modules\Foundation\Services\SettingService::class)->get('currency_symbol') ?? '');
    $compact = $layout === 3;
    $pages = collect($notices)->chunk($compact ? 3 : 1);
@endphp
@forelse($pages as $page)
    <div class="page {{ $loop->last ? 'is-last' : '' }}">
        @foreach($page as $n)
            @include('printing::sheets.due_notice', ['n' => $n, 'compact' => $compact, 'due_by' => $due_by, 'today' => $today, 'cur' => $cur])
        @endforeach
        @if($loop->last && $truncated)
            <div class="note">{{ __('p2.truncated_note', ['n' => \Modules\Printing\Services\SheetService::CAP]) }}</div>
        @endif
    </div>
@empty
    <div class="page is-last">
        @include('printing::sheets.header', ['doc' => __('p2.due_notices_title')])
        <div class="empty">{{ __('p2.nobody_owes') }}</div>
    </div>
@endforelse
@endsection
