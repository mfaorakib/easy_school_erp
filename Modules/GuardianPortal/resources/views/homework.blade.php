@extends('guardianportal::layouts.portal')

@section('title', __('ui.homework'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.homework') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    <div class="card">
        @if($homework->isEmpty())
            <div class="empty">{{ __('ui.no_records') }}</div>
        @else
            <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.subject') }}</th>
                        <th>{{ __('ui.homework') }}</th>
                        <th>{{ __('ui.teacher') }}</th>
                        <th>{{ __('ui.date') }}</th>
                        <th>{{ __('ui.submit_by') }}</th>
                        <th>{{ __('ui.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($homework as $hw)
                    @php($mine = $marked->get($hw->id))
                    <tr>
                        <td>{{ $hw->subject?->name ?? '—' }}</td>
                        <td>
                            <strong>{{ $hw->title }}</strong>
                            @if($hw->description)
                                <div style="color:var(--muted);font-size:.85rem">{{ $hw->description }}</div>
                            @endif
                        </td>
                        <td>{{ $hw->teacher?->displayName() ?? '—' }}</td>
                        <td>{{ $hw->homework_date?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $hw->submission_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            @if($mine && $mine->is_complete)
                                <span class="badge">{{ __('ui.complete') }}</span>
                                @if($hw->evaluation_marks && $mine->obtained_marks !== null)
                                    <div>{{ __('ui.marks') }}: {{ (float) $mine->obtained_marks }} / {{ (float) $hw->evaluation_marks }}</div>
                                @endif
                                @if($mine->comment)
                                    <div style="color:var(--muted);font-size:.85rem">{{ $mine->comment }}</div>
                                @endif
                            @else
                                <span class="badge">{{ __('ui.pending') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
@endsection
