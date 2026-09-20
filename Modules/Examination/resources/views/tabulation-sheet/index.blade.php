@extends('layouts.admin')
@section('title', __('ui.tabulation_sheet'))

@section('content')
<div class="page-head"><h1>{{ __('ui.tabulation_sheet') }}</h1>
    <a href="{{ route('exam.results.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a>
</div>

<div class="card">
    <form method="GET" action="{{ route('exam.tabulationSheet.index') }}">
        <div class="grid">
            <div><label>{{ __('ui.exams') }}</label>
                <select name="exam_id"><option value="">—</option>
                    @foreach($exams as $e)<option value="{{ $e->id }}" {{ $examId == $e->id ? 'selected' : '' }}>{{ $e->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.classes') }}</label>
                <select name="class_id"><option value="">—</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}" {{ $classId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.sections') }}</label>
                <select name="section_id"><option value="">—</option>
                    @foreach($sections as $s)<option value="{{ $s->id }}" {{ $sectionId == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                </select></div>
            <div style="display:flex;align-items:flex-end;gap:.5rem"><button class="btn">{{ __('ui.load') }}</button></div>
        </div>
    </form>

    @if($examId && $classId && $sectionId)
        <div style="margin-top:1rem">
            <a href="{{ route('exam.tabulationSheet.show', [$examId, $classId, $sectionId]) }}" class="btn" target="_blank">
                <i class="fa-solid fa-table" aria-hidden="true"></i> {{ __('ui.tabulation_sheet') }}
            </a>
        </div>
    @endif
</div>
@endsection
