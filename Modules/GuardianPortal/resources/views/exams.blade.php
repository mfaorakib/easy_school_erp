@extends('guardianportal::layouts.portal')

@section('title', __('ui.exam_routine'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.exam_routine') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    @if($exams->isEmpty())
        <div class="card"><div class="empty">{{ __('ui.no_records') }}</div></div>
    @else
        <div class="card">
            <form method="GET" action="{{ route('portal.children.exams', $student->id) }}">
                <label>{{ __('ui.exams') }}</label>
                <div style="display:flex;gap:.6rem;flex-wrap:wrap">
                    <select name="exam_id" style="flex:1;min-width:200px" onchange="this.form.submit()">
                        @foreach($exams as $e)
                            <option value="{{ $e->id }}" {{ $examId == $e->id ? 'selected' : '' }}>
                                {{ $e->name }}@if($e->type) — {{ $e->type->name }}@endif
                            </option>
                        @endforeach
                    </select>
                    <noscript><button class="btn">{{ __('ui.load') }}</button></noscript>
                </div>
            </form>
        </div>

        <div class="card">
            @if($schedule->isEmpty())
                <div class="empty">{{ __('ui.no_records') }}</div>
            @else
                <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('ui.subject') }}</th>
                            <th>{{ __('ui.date') }}</th>
                            <th>{{ __('ui.time') }}</th>
                            <th>{{ __('ui.duration') }}</th>
                            <th>{{ __('ui.room') }}</th>
                            <th>{{ __('ui.full_mark') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($schedule as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->subject?->name ?? '—' }}</strong>
                                @if($row->hasPractical())
                                    <span class="badge">{{ __('ui.practical') }}</span>
                                @endif
                            </td>
                            <td>{{ $row->exam_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ \App\Support\ExamTime::range($row->start_time, $row->end_time) }}</td>
                            <td>{{ \App\Support\ExamTime::duration($row->durationMinutes()) }}</td>
                            <td>{{ $row->room ?: '—' }}</td>
                            <td>{{ (int) $row->combinedFullMark() }}</td>
                        </tr>
                        @if($row->hasPractical() && $row->practical_date)
                            {{-- The practical is usually a different day, so it gets its
                                 own line rather than being hidden inside the theory row. --}}
                            <tr>
                                <td style="padding-inline-start:1.5rem;color:var(--muted)">
                                    &#8627; {{ __('ui.practical') }}
                                </td>
                                <td>{{ $row->practical_date->format('d M Y') }}</td>
                                <td>{{ \App\Support\ExamTime::range($row->practical_start_time, $row->practical_end_time) }}</td>
                                <td>{{ \App\Support\ExamTime::duration($row->practicalDurationMinutes()) }}</td>
                                <td>—</td>
                                <td>{{ (int) $row->practical_full_mark }}</td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endif
        </div>
    @endif
@endsection
