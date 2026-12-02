@extends('guardianportal::layouts.portal')

@section('title', __('ui.results'))

@section('content')
    @php $multiYear = $showAll || $academicYears->count() > 1; @endphp

    <x-gp::page-header :title="__('ui.results')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    {{-- Session picker: shows only the sessions this student has results in.
         Switching it changes this page alone, never the school's active year. --}}
    @if($academicYears->count() > 1)
        <x-gp::card>
            <form method="GET" action="{{ route('portal.children.results', $student->id) }}">
                <div class="inline-form">
                    <div class="field">
                        <label for="year">{{ __('ui.academic_year') }}</label>
                        <select id="year" name="year" onchange="this.form.submit()">
                            @foreach($academicYears as $ay)
                                <option value="{{ $ay->id }}" {{ (! $showAll && optional($year)->id == $ay->id) ? 'selected' : '' }}>{{ $ay->title }}</option>
                            @endforeach
                            <option value="all" {{ $showAll ? 'selected' : '' }}>{{ __('ui.all') }}</option>
                        </select>
                    </div>
                    <noscript><button type="submit" class="btn">{{ __('ui.load') }}</button></noscript>
                </div>
            </form>
        </x-gp::card>
    @endif

    @if($results->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="chart-line" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.exams') }}</th>
                @if($multiYear)<th>{{ __('ui.academic_year') }}</th>@endif
                <th>{{ __('ui.total_marks') }}</th>
                <th>GPA</th>
                <th>{{ __('ui.grade') }}</th>
                <th>{{ __('ui.result') }}</th>
            </x-slot:head>
            @foreach($results as $r)
                <tr>
                    <td data-primary>
                        <strong>{{ $r->exam?->name ?? '—' }}</strong>
                        @if($r->exam?->type)<x-gp::badge tone="info">{{ $r->exam->type->name }}</x-gp::badge>@endif
                    </td>
                    @if($multiYear)<td data-label="{{ __('ui.academic_year') }}">{{ $r->academicYear?->title ?? '—' }}</td>@endif
                    <td data-label="{{ __('ui.total_marks') }}" class="num">{{ (int) $r->total_marks }} / {{ (int) $r->total_full_mark }}</td>
                    <td data-label="GPA" class="num strong">{{ number_format($r->gpa, 2) }}</td>
                    <td data-label="{{ __('ui.grade') }}" class="strong">{{ $r->grade ?? '—' }}</td>
                    <td data-label="{{ __('ui.result') }}">
                        <x-gp::badge :tone="$r->is_pass ? 'success' : 'danger'" :dot="true">{{ $r->is_pass ? __('ui.pass') : __('ui.fail') }}</x-gp::badge>
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$results"/>
    @endif
@endsection
