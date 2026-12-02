@extends('documents::print.layout', ['title' => $paper->name])

@section('print-styles')
    @php
        $template  = $template ?? \Modules\QuestionBank\Models\QbPaperTemplate::current();
        // Printed raw into the stylesheet below, so only ever a real hex colour
        // (a value saved before the controller validated it could be anything).
        $accent    = preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', (string) $template->accent_color) ? $template->accent_color : '#4f46e5';
        $fontStack = match ($template->font_family ?? 'bangla') {
            'sans'  => "'Segoe UI',system-ui,sans-serif",
            'serif' => "Georgia,'Times New Roman',serif",
            default => "'Kalpurush','Segoe UI',system-ui,'Noto Sans Bengali',sans-serif",
        };
        $columns = in_array($template->columns, [1, 2], true) ? $template->columns : 1;
    @endphp
    .qbpaper{background:#fff;max-width:{{ $columns === 2 ? '980px' : '800px' }};margin:24px auto;padding:24px 28px;padding:clamp(1rem,4vw,2.2rem) clamp(1rem,5vw,2.5rem);box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb;font-family:{{ $fontStack }};position:relative;overflow:hidden}
    .qbpaper .top{text-align:center;border-bottom:3px double {{ $accent }};padding-bottom:12px;margin-bottom:16px}
    .qbpaper .top .logo{max-height:60px;object-fit:contain;margin-bottom:6px}
    .qbpaper .top h2{margin:0;font-size:1.4rem;color:#1e293b}
    .qbpaper .top .meta{color:#475569;font-size:.92rem;margin-top:4px}
    .qbpaper .instructions{font-style:italic;color:#475569;margin-bottom:16px}
    .qbpaper ol.questions{padding-inline-start:1.25rem;margin:0}
    @if($columns === 2)
    .qbpaper ol.questions{column-count:2;column-gap:32px}
    @media (max-width:640px){ .qbpaper ol.questions{column-count:1} }
    @endif
    @media (max-width:640px){ .qbpaper .watermark{font-size:3rem} .qbpaper{margin:12px auto} }
    .qbpaper ol.questions>li{margin-bottom:1rem;break-inside:avoid}
    .qbpaper .marks{font-weight:700;color:{{ $accent }}}
    .qbpaper ul.options{list-style-type:lower-alpha;margin:.4rem 0 0;padding-inline-start:1.4rem}
    .qbpaper ul.options>li{margin-bottom:.2rem}
    .qbpaper .footer-note{text-align:center;font-size:.8rem;color:#64748b;margin-top:20px;border-top:1px solid #e5e7eb;padding-top:8px}
    .qbpaper .watermark{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:5rem;font-weight:800;color:rgba(15,23,42,.06);transform:rotate(-30deg);pointer-events:none;white-space:nowrap;z-index:0}
    .qbpaper .top,.qbpaper .instructions,.qbpaper ol.questions,.qbpaper .footer-note{position:relative;z-index:1}
@endsection

@section('documents')
@php($schoolName = \App\Support\School::name())
<div class="qbpaper">
    @if($template->show_watermark)
        <div class="watermark">{{ $template->watermark_text ?: 'DRAFT' }}</div>
    @endif
    <div class="top">
        @if($template->logo_path)
            <img class="logo" src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="">
        @endif
        <h2>{{ $schoolName }}</h2>
        <div style="font-weight:600;color:#334155">{{ $paper->name }}</div>
        <div class="meta">
            {{ $paper->schoolClass->name ?? '' }} — {{ $paper->subject->name ?? '' }}<br>
            @if($paper->exam_date)
                {{ __('ui.date') }}: {{ $paper->exam_date->format('d M Y') }} &nbsp;|&nbsp;
            @endif
            {{ __('ui.qb_total_marks') }}: {{ $paper->total_marks }}
            @if($paper->duration_minutes)
                &nbsp;|&nbsp; {{ __('ui.qb_duration') }}: {{ $paper->duration_minutes }} {{ __('ui.qb_minutes') }}
            @endif
        </div>
    </div>

    @if($paper->instructions)
        <p class="instructions">{{ $paper->instructions }}</p>
    @endif

    <ol class="questions">
        @foreach($questions as $q)
            <li>
                {{ $q->question_text }} <span class="marks">[{{ $paper->marksFor($q) }}]</span>
                @if($q->type === 'mcq')
                    <ul class="options">
                        @foreach($q->options as $opt)<li>{{ $opt->option_text }}</li>@endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>

    @if($template->footer_note)
        <div class="footer-note">{{ $template->footer_note }}</div>
    @endif
</div>
@endsection
