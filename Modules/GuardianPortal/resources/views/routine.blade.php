@extends('guardianportal::layouts.portal')

@section('title', __('ui.class_routine'))

@section('content')
    <div class="page-head">
        <h1>{{ __('ui.class_routine') }}</h1>
        <a href="{{ route('portal.children.show', $student->id) }}" class="btn btn-ghost">&larr; {{ $student->full_name }}</a>
    </div>

    <div class="card">
        @if(is_null($grid) || $grid['entries']->isEmpty())
            <div class="empty">{{ __('ui.no_records') }}</div>
        @else
            <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.period') }}</th>
                        @foreach($grid['days'] as $day)
                            <th>{{ ucfirst($day) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                @foreach($grid['periods'] as $period)
                    <tr>
                        <td>
                            <strong>{{ $period->name }}</strong><br>
                            <small>{{ $period->timeLabel() }}</small>
                        </td>
                        @if($period->is_break)
                            <td colspan="{{ count($grid['days']) }}">{{ __('ui.break') }}</td>
                        @else
                            @foreach($grid['days'] as $day)
                                @php($entry = $grid['entries']->get($period->id.'|'.$day))
                                <td>
                                    @if(is_null($entry))
                                        <span class="badge">—</span>
                                    @else
                                        <strong>{{ $entry->subject?->name }}</strong><br>
                                        <small>
                                            {{ $entry->teacher?->displayName() }}@if($entry->classroom?->room_no) · {{ $entry->classroom->room_no }}@endif
                                        </small>
                                    @endif
                                </td>
                            @endforeach
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
@endsection
