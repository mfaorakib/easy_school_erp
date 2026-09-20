@extends('layouts.admin')
@section('title', $paper->name)

@section('content')
<div class="page-head"><h1>{{ $paper->name }}</h1>
    <div class="actions">
        <a href="{{ route('qb.papers.pdf', $paper) }}" target="_blank" class="btn">{{ __('ui.qb_view_pdf') }}</a>
        <button onclick="window.print()" class="btn btn-ghost">{{ __('ui.print') }}</button>
        <a href="{{ route('qb.papers.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a>
    </div>
</div>

<div class="card qb-print-area">
    <div style="text-align:center;margin-bottom:1rem">
        <h2 style="margin:0">{{ \Modules\Builder\Models\SiteSetting::current()->site_name }}</h2>
        <div style="font-weight:600">{{ $paper->name }}</div>
        <div>{{ $paper->schoolClass->name ?? '' }} — {{ $paper->subject->name ?? '' }}</div>
        <div>
            @if($paper->exam_date) {{ __('ui.date') }}: {{ $paper->exam_date->format('d M Y') }} &nbsp;|&nbsp; @endif
            {{ __('ui.qb_total_marks') }}: {{ $paper->total_marks }}
            @if($paper->duration_minutes) &nbsp;|&nbsp; {{ __('ui.qb_duration') }}: {{ $paper->duration_minutes }} {{ __('ui.qb_minutes') }} @endif
        </div>
    </div>

    @if($paper->instructions)
        <p><em>{{ $paper->instructions }}</em></p>
    @endif

    <ol style="padding-left:1.25rem">
        @foreach($questions as $q)
            <li style="margin-bottom:1rem">
                <div>{{ $q->question_text }} <strong>[{{ $paper->marksFor($q) }}]</strong></div>
                @if($q->type === 'mcq')
                    <ul style="list-style:lower-alpha;margin-top:.35rem">
                        @foreach($q->options as $opt)<li>{{ $opt->option_text }}</li>@endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>
</div>

<style>
@media print {
    .page-head, .btn { display: none !important; }
    .qb-print-area { border: none !important; box-shadow: none !important; }
}
</style>
@endsection
