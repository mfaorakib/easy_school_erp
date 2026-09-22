@extends('guardianportal::layouts.portal')

@section('title', __('ui.results'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.results') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    <div class="card">
        @if($results->isEmpty())
            <div class="empty">{{ __('ui.no_records') }}</div>
        @else
            <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.exams') }}</th>
                        <th>{{ __('ui.total_marks') }}</th>
                        <th>GPA</th>
                        <th>{{ __('ui.grade') }}</th>
                        <th>{{ __('ui.result') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($results as $r)
                    <tr>
                        <td>
                            <strong>{{ $r->exam?->name ?? '—' }}</strong>
                            @if($r->exam?->type)<span class="badge">{{ $r->exam->type->name }}</span>@endif
                        </td>
                        <td>{{ (int) $r->total_marks }} / {{ (int) $r->total_full_mark }}</td>
                        <td>{{ number_format($r->gpa, 2) }}</td>
                        <td>{{ $r->grade ?? '—' }}</td>
                        <td>
                            @if($r->is_pass)
                                <span class="badge" style="color:var(--success)">{{ __('ui.pass') }}</span>
                            @else
                                <span class="badge" style="color:var(--danger)">{{ __('ui.fail') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            {{ $results->links() }}
        @endif
    </div>
@endsection
