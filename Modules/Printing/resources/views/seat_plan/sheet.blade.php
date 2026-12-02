{{--
    One room's seating chart (a sheet of its own). Shared by the single-room and all-rooms pages.
    Needs: $exam, $room (['classroom' => Classroom|null, 'assignments' => Collection]), $last (bool).
    A table lays out the header, not flexbox, so the PDF renderer (mPDF has no flexbox) keeps it on one line.
--}}
<div class="seatp {{ $last ? 'is-last' : '' }}">
    <table class="hd">
        <tr>
            <td>
                <div class="school">{{ \App\Support\School::name() }}</div>
                <h2>{{ $exam->name }}</h2>
            </td>
            <td class="r">{{ __('ui.classroom') }}: {{ optional($room['classroom'])->room_no }}</td>
        </tr>
    </table>
    <div class="tbl"><table class="grid">
        <thead>
            <tr>
                <th>{{ __('ui.bench') }}</th>
                <th>{{ __('ui.seat') }}</th>
                <th>{{ __('p1.roll_no') }}</th>
                <th class="name">{{ __('p1.student_name') }}</th>
                <th>{{ __('p1.class_section') }}</th>
            </tr>
        </thead>
        <tbody>
        @forelse(($room['assignments'] ?? []) as $a)
            <tr>
                <td>{{ $a->bench_no }}</td>
                <td>{{ $a->seat_no }}</td>
                <td>{{ $a->roll_no }}</td>
                <td class="name">{{ optional($a->student)->full_name }}</td>
                <td>{{ optional($a->schoolClass)->name }}/{{ optional($a->section)->name }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="padding:20px;color:#64748b">{{ __('p1.no_seats_assigned') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
