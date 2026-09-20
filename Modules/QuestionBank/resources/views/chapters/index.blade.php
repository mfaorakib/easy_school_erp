@extends('layouts.admin')
@section('title', __('ui.qb_chapters'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_chapters') }}</h1>
    <div class="actions">
        <a href="{{ route('qb.settings.edit') }}" class="btn btn-ghost">{{ __('ui.settings') }}</a>
        <a href="{{ route('qb.chapters.create') }}" class="btn">+ {{ __('ui.add') }}</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('qb.chapters.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap">
        <select name="class_id" onchange="this.form.submit()">
            <option value="">{{ __('ui.classes') }}: {{ __('ui.all') }}</option>
            @foreach($classes as $c)<option value="{{ $c->id }}" {{ (string) $classId === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
        </select>
        <select name="subject_id" onchange="this.form.submit()">
            <option value="">{{ __('ui.subjects') }}: {{ __('ui.all') }}</option>
            @foreach($subjects as $s)<option value="{{ $s->id }}" {{ (string) $subjectId === (string) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
        </select>
    </form>
</div>

<div class="card">
    @if($chapters->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.name') }}</th><th>{{ __('ui.classes') }}</th><th>{{ __('ui.subjects') }}</th><th>{{ __('ui.qb_questions') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($chapters as $c)
            <tr>
                <td><a href="{{ route('qb.questions.index', ['qb_chapter_id' => $c->id]) }}">{{ $c->name }}</a></td>
                <td>{{ $c->schoolClass->name ?? '—' }}</td>
                <td>{{ $c->subject->name ?? '—' }}</td>
                <td><span class="badge">{{ $c->questions_count }}</span></td>
                <td class="actions">
                    <a href="{{ route('qb.chapters.edit', $c) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('qb.chapters.destroy', $c) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')" style="display:inline">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
