@extends('guardianportal::layouts.portal')

@section('title', __('ui.exam_routine'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.exam_routine')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    @if($exams->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="file-pen" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::card>
            <form method="GET" action="{{ route('portal.children.exams', $student->id) }}">
                <div class="inline-form">
                    <div class="field">
                        <label for="exam_id">{{ __('ui.exams') }}</label>
                        <select id="exam_id" name="exam_id" onchange="this.form.submit()">
                            @foreach($exams as $e)
                                <option value="{{ $e->id }}" {{ $examId == $e->id ? 'selected' : '' }}>
                                    {{ $e->name }}@if($e->type) — {{ $e->type->name }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <noscript><button type="submit" class="btn">{{ __('ui.load') }}</button></noscript>
                </div>
            </form>
        </x-gp::card>

        @if($schedule->isEmpty())
            <x-gp::card>
                <x-gp::empty-state icon="file-pen" :text="__('ui.no_records')"/>
            </x-gp::card>
        @else
            <x-gp::table>
                <x-slot:head>
                    <th>{{ __('ui.subject') }}</th>
                    <th>{{ __('ui.date') }}</th>
                    <th>{{ __('ui.time') }}</th>
                    <th>{{ __('ui.duration') }}</th>
                    <th>{{ __('ui.room') }}</th>
                    <th>{{ __('ui.full_mark') }}</th>
                </x-slot:head>
                @foreach($schedule as $row)
                    <tr>
                        <td data-primary>
                            <strong>{{ $row->subject?->name ?? '—' }}</strong>
                            @if($row->hasPractical())
                                <x-gp::badge tone="warning">{{ __('ui.practical') }}</x-gp::badge>
                            @endif
                        </td>
                        <td data-label="{{ __('ui.date') }}" class="strong">{{ F::date($row->exam_date, 'D, d M Y') }}</td>
                        <td data-label="{{ __('ui.time') }}" class="num">{{ \App\Support\ExamTime::range($row->start_time, $row->end_time) }}</td>
                        <td data-label="{{ __('ui.duration') }}">{{ \App\Support\ExamTime::duration($row->durationMinutes()) }}</td>
                        <td data-label="{{ __('ui.room') }}">{{ $row->room ?: '—' }}</td>
                        <td data-label="{{ __('ui.full_mark') }}" class="num">{{ (int) $row->combinedFullMark() }}</td>
                    </tr>
                    @if($row->hasPractical() && $row->practical_date)
                        {{-- The practical is usually a different day, so it gets its
                             own line rather than being hidden inside the theory row. --}}
                        <tr class="sub-row">
                            <td data-primary>&#8627; {{ $row->subject?->name }} · {{ __('ui.practical') }}</td>
                            <td data-label="{{ __('ui.date') }}">{{ F::date($row->practical_date, 'D, d M Y') }}</td>
                            <td data-label="{{ __('ui.time') }}" class="num">{{ \App\Support\ExamTime::range($row->practical_start_time, $row->practical_end_time) }}</td>
                            <td data-label="{{ __('ui.duration') }}">{{ \App\Support\ExamTime::duration($row->practicalDurationMinutes()) }}</td>
                            <td data-label="{{ __('ui.room') }}">—</td>
                            <td data-label="{{ __('ui.full_mark') }}" class="num">{{ (int) $row->practical_full_mark }}</td>
                        </tr>
                    @endif
                @endforeach
            </x-gp::table>
        @endif
    @endif
@endsection
