@extends('layouts.admin')
@section('title', __('ui.qb_ai_generate'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_ai_generate') }}</h1>
    <div class="actions">
        <a href="{{ route('qb.questions.index') }}" class="btn btn-ghost">{{ __('ui.qb_questions') }}</a>
        <a href="{{ route('qb.uploads.create') }}" class="btn">+ {{ __('ui.qb_upload_pdf') }}</a>
    </div>
</div>

<div class="card">
    @if($uploads->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.qb_chapters') }}</th><th>{{ __('ui.file') }}</th><th>{{ __('ui.type') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('ui.qb_questions') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($uploads as $u)
            <tr>
                <td>{{ $u->schoolClass->name ?? '' }} — {{ $u->subject->name ?? '' }} — {{ $u->chapter->name ?? '' }}</td>
                <td>{{ $u->original_filename }}</td>
                <td>{{ strtoupper($u->question_type) }}</td>
                <td>
                    <span class="badge">{{ ucfirst($u->status) }}</span>
                    @if($u->status === 'failed')<div style="font-size:.8em;color:#dc2626">{{ \Illuminate\Support\Str::limit($u->error_message, 80) }}</div>@endif
                </td>
                <td>{{ $u->questions_count }}</td>
                <td class="actions">
                    <a href="{{ route('qb.uploads.show', $u) }}" class="btn btn-sm btn-ghost">{{ __('ui.view') }}</a>
                    <form method="POST" action="{{ route('qb.uploads.destroy', $u) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')" style="display:inline">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $uploads->links() }}</div>
    @endif
</div>
@endsection
