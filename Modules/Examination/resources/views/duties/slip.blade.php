@extends('examination::duties.print')

@section('sheet')
    <div class="sub"><strong>{{ __('p8.duty_slip') }}</strong>@if($exam) — {{ $exam->name }}@endif</div>

    <table class="grid" style="margin-bottom:.8rem">
        <tr><th style="width:25%">{{ __('ui.staff') }}</th><td>{{ $teacher->full_name }}</td><th style="width:20%">{{ __('p8.staff_no') }}</th><td>{{ $teacher->staff_no ?: '—' }}</td></tr>
        <tr><th>{{ __('p8.designation') }}</th><td colspan="3">{{ $teacher->designation?->title ?: '—' }}</td></tr>
    </table>

    @if($duties->isEmpty())
        <div class="empty">{{ __('p8.slip_empty') }}</div>
    @else
        <table class="grid">
            <thead><tr>
                <th class="n">#</th>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('p8.time') }}</th>
                @unless($exam)<th>{{ __('ui.exam') }}</th>@endunless
                <th>{{ __('ui.room') }}</th>
                <th>{{ __('ui.role') }}</th>
                <th>{{ __('ui.status') }}</th>
            </tr></thead>
            <tbody>
                @foreach($duties as $d)
                    <tr>
                        <td class="n">{{ $loop->iteration }}</td>
                        <td>{{ $d->duty_date?->format('d M Y') }}</td>
                        <td>{{ $d->timeLabel() }}</td>
                        @unless($exam)<td>{{ $d->exam?->name }}</td>@endunless
                        <td>{{ $d->classroom?->room_no ?: __('p8.post_row') }}</td>
                        <td>{{ __('p8.role_'.$d->role) }}</td>
                        <td>{{ __('p8.status_'.$d->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted">{{ __('p8.slip_count', ['n' => $duties->count()]) }}</p>
    @endif
@endsection
