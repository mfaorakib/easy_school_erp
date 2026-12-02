@extends('examination::duties.print')

@section('sheet')
    <div class="sub"><strong>{{ __('p8.duty_roster') }}</strong> — {{ $exam->name }}</div>

    @forelse($byDate as $date => $duties)
        <h3 class="day">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, d F Y') }}</h3>
        <table class="grid">
            <thead><tr>
                <th class="n">#</th>
                <th>{{ __('p8.time') }}</th>
                <th>{{ __('ui.room') }}</th>
                <th>{{ __('ui.staff') }}</th>
                <th>{{ __('ui.role') }}</th>
                <th>{{ __('ui.notes') }}</th>
            </tr></thead>
            <tbody>
                @foreach($duties as $d)
                    <tr>
                        <td class="n">{{ $loop->iteration }}</td>
                        <td>{{ $d->timeLabel() }}@if($d->shift)<div class="muted">{{ $d->shift }}</div>@endif</td>
                        <td>{{ $d->classroom?->room_no ?: __('p8.post_row') }}</td>
                        <td>{{ $d->teacher?->full_name ?? '—' }}@if($d->teacher?->designation)<div class="muted">{{ $d->teacher->designation->title }}</div>@endif</td>
                        <td>{{ __('p8.role_'.$d->role) }}</td>
                        <td>{{ $d->notes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <div class="empty">{{ __('p8.roster_empty') }}</div>
    @endforelse
@endsection
