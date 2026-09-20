@extends('layouts.admin')
@section('title', __('ui.qb_papers'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_papers') }}</h1>
    <a href="{{ route('qb.papers.create') }}" class="btn">+ {{ __('ui.qb_create_paper') }}</a></div>

<div class="card">
    @if($papers->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.name') }}</th><th>{{ __('ui.classes') }}</th><th>{{ __('ui.subjects') }}</th><th>{{ __('ui.qb_total_marks') }}</th><th>{{ __('ui.qb_questions') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($papers as $p)
            <tr>
                <td>{{ $p->name }}</td>
                <td>{{ $p->schoolClass->name ?? '' }}</td>
                <td>{{ $p->subject->name ?? '' }}</td>
                <td>{{ $p->total_marks }}</td>
                <td>{{ $p->questions_count }}</td>
                <td class="actions">
                    <a href="{{ route('qb.papers.show', $p) }}" class="btn btn-sm btn-ghost">{{ __('ui.view') }}</a>
                    <a href="{{ route('qb.papers.pdf', $p) }}" target="_blank" class="btn btn-sm btn-ghost">{{ __('ui.qb_view_pdf') }}</a>
                    <form method="POST" action="{{ route('qb.papers.destroy', $p) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')" style="display:inline">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $papers->links() }}</div>
    @endif
</div>
@endsection
