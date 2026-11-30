@extends('guardianportal::layouts.portal')

@section('title', __('ui.lessons'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.lessons') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    @if($lessons->isEmpty())
        <div class="card"><div class="empty">{{ __('ui.no_records') }}</div></div>
    @else
        @foreach($lessons as $lesson)
            @php($done = $lesson->topics->where('is_complete', true)->count())
            @php($total = $lesson->topics->count())
            <div class="card">
                <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                    <div>
                        <strong>{{ $lesson->title }}</strong>
                        <div style="color:var(--muted);font-size:.85rem">
                            {{ $lesson->subject?->name ?? '—' }}
                            @if($lesson->teacher) · {{ $lesson->teacher->displayName() }} @endif
                            @if($lesson->lesson_date) · {{ $lesson->lesson_date->format('d M Y') }} @endif
                        </div>
                    </div>
                    @if($total > 0)
                        <span class="badge">{{ __('ui.progress') }}: {{ (int) round($done / $total * 100) }}%</span>
                    @endif
                </div>
                @if($lesson->description)
                    <p style="margin:.6rem 0 0">{{ $lesson->description }}</p>
                @endif
                @if($total > 0)
                    <ul style="margin:.6rem 0 0;padding-inline-start:1.2rem">
                        @foreach($lesson->topics as $topic)
                            <li style="{{ $topic->is_complete ? 'color:var(--muted);text-decoration:line-through' : '' }}">{{ $topic->title }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    @endif
@endsection
