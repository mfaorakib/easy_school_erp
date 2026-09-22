@extends('guardianportal::layouts.portal')

@section('title', __('ui.results'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.results') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    {{-- Session picker: shows only the sessions this student has results in.
         Switching it changes this page alone, never the school's active year. --}}
    @if($academicYears->count() > 1)
        <div class="card" style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
            <label for="year" style="margin:0">{{ __('ui.academic_year') }}</label>
            <select id="year" style="width:auto"
                    onchange="location.href='{{ route('portal.children.results', $student->id) }}?year='+this.value">
                @foreach($academicYears as $ay)
                    <option value="{{ $ay->id }}" {{ (! $showAll && optional($year)->id == $ay->id) ? 'selected' : '' }}>
                        {{ $ay->title }}
                    </option>
                @endforeach
                <option value="all" {{ $showAll ? 'selected' : '' }}>{{ __('ui.all') }}</option>
            </select>
        </div>
    @endif

    <div class="card">
        @if($results->isEmpty())
            <div class="empty">{{ __('ui.no_records') }}</div>
        @else
            <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.exams') }}</th>
                        @if($showAll || $academicYears->count() > 1)
                            <th>{{ __('ui.academic_year') }}</th>
                        @endif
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
                        @if($showAll || $academicYears->count() > 1)
                            <td>{{ $r->academicYear?->title ?? '—' }}</td>
                        @endif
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
