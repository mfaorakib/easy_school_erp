@extends('layouts.admin')
@section('title', __('p8.duty_board'))

@section('content')
<x-ui.page-head :title="__('p8.duty_board')" :subtitle="__('p8.duty_board_sub')">
    <a href="{{ route('exam.duties.index', array_filter(['exam_id' => $exam?->id])) }}" class="btn btn-ghost"><i class="fa-solid fa-list" aria-hidden="true"></i>{{ __('p8.duty_log') }}</a>
    @if($exam)
        <a href="{{ route('exam.duties.roster', $exam) }}" class="btn btn-ghost" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p8.duty_roster') }}</a>
    @endif
</x-ui.page-head>

{{-- Which exam, day and sitting? Reloading recomputes who is busy at that time. --}}
<x-form :action="route('exam.duties.board')" method="GET" :submit="__('p8.show_board')">
    <x-form.select name="exam_id" :label="__('ui.exam')" :options="$exams" :value="$exam?->id" required col="4" />
    <x-form.input type="date" name="date" :label="__('ui.date')" :value="$date" min="2000-01-01" max="2100-12-31" required col="2" />
    <x-form.input type="time" name="start_time" :label="__('p8.start_time')" :value="$start" required col="2" />
    <x-form.input type="time" name="end_time" :label="__('p8.end_time')" :value="$end" required col="2" />
    <x-form.input name="shift" :label="__('p8.shift')" :value="$shift" maxlength="60" :placeholder="__('p8.shift_ph')" col="2" />
    @if($dates)
        <div class="es-field" style="grid-column:1/-1">
            <span class="ui-cell-sub">{{ __('p8.paper_dates') }}</span>
            @foreach($dates as $d)
                <a href="{{ route('exam.duties.board', ['exam_id' => $exam->id, 'date' => $d]) }}" class="ui-badge is-{{ $d === $date ? 'success' : 'muted' }}" style="margin:.15rem;text-decoration:none">{{ \Illuminate\Support\Carbon::parse($d)->format('d M') }}</a>
            @endforeach
        </div>
    @endif
</x-form>

@if(! $exam)
    <x-ui.empty :text="__('p8.board_pick_exam')" icon="fa-clipboard-list" />
@elseif(! $ready)
    <x-ui.empty :text="__('p8.board_pick_slot')" icon="fa-clock" />
@else
    @if($busyCount > 0)
        <div class="card" style="margin:1rem 0;border-inline-start:4px solid #d97706">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('p8.board_busy_note', ['n' => $busyCount]) }}
        </div>
    @endif

    @can('examination.create')
        <x-form :action="route('exam.duties.board.store')" :submit="__('p8.save_board')" :cancel="route('exam.duties.index', ['exam_id' => $exam->id])" grid="false">
            <input type="hidden" name="exam_id" value="{{ $exam->id }}">
            <input type="hidden" name="duty_date" value="{{ $date }}">
            <input type="hidden" name="start_time" value="{{ $start }}">
            <input type="hidden" name="end_time" value="{{ $end }}">
            <input type="hidden" name="shift" value="{{ $shift }}">

            <h2 style="margin:0 0 .25rem;font-size:1.05rem">{{ $exam->name }} — {{ \Illuminate\Support\Carbon::parse($date)->format('d M Y') }}, {{ $start }} – {{ $end }}@if($shift) · {{ $shift }}@endif</h2>
            <p class="ui-cell-sub" style="margin:0 0 .75rem">{{ __('p8.board_rows_hint') }}</p>

            <div class="ui-table-wrap">
                <table class="es-table no-stack">
                    <thead>
                        <tr>
                            <th class="col-fit col-sl">#</th>
                            <th>{{ __('ui.room') }}</th>
                            <th style="min-width:15rem">{{ __('ui.staff') }}</th>
                            <th style="min-width:11rem">{{ __('ui.role') }}</th>
                            <th>{{ __('ui.notes') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $i = 0; @endphp
                        @foreach($rooms as $room)
                            @php $row = $i++; $here = $existingByRoom->get($room->id, collect()); @endphp
                            <tr>
                                <td class="col-fit col-sl">{{ $row + 1 }}</td>
                                <td>
                                    <div class="ui-cell-title">{{ $room->room_no }}</div>
                                    @foreach($here as $e)
                                        <div class="ui-cell-sub">{{ $e->teacher?->full_name }} · {{ $e->timeLabel() }} <x-ui.badge :status="$e->status" :label="__('p8.status_'.$e->status)" /></div>
                                    @endforeach
                                    <input type="hidden" name="rows[{{ $row }}][classroom_id]" value="{{ $room->id }}">
                                </td>
                                <td><x-form.select :name="'rows['.$row.'][teacher_id]'" :options="$teacherOptions" :placeholder="__('p8.nobody')" /></td>
                                <td><x-form.select :name="'rows['.$row.'][role]'" :options="$roles" :blank="false" :value="'invigilator'" /></td>
                                <td><x-form.input :name="'rows['.$row.'][notes]'" maxlength="500" /></td>
                            </tr>
                        @endforeach
                        @for($p = 0; $p < $postRows; $p++)
                            @php $row = $i++; @endphp
                            <tr>
                                <td class="col-fit col-sl">{{ $row + 1 }}</td>
                                <td>
                                    <div class="ui-cell-title">{{ __('p8.post_row') }}</div>
                                    @foreach(($p === 0 ? $existingByRoom->get(0, collect()) : collect()) as $e)
                                        <div class="ui-cell-sub">{{ $e->teacher?->full_name }} · {{ $e->timeLabel() }} <x-ui.badge :status="$e->status" :label="__('p8.status_'.$e->status)" /></div>
                                    @endforeach
                                    <input type="hidden" name="rows[{{ $row }}][classroom_id]" value="">
                                </td>
                                <td><x-form.select :name="'rows['.$row.'][teacher_id]'" :options="$teacherOptions" :placeholder="__('p8.nobody')" /></td>
                                <td><x-form.select :name="'rows['.$row.'][role]'" :options="$roles" :blank="false" :value="'hall_supervisor'" /></td>
                                <td><x-form.input :name="'rows['.$row.'][notes]'" maxlength="500" :placeholder="__('p8.post_ph')" /></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </x-form>
    @endcan

    {{-- Everything already on the roster for this exam and day. --}}
    <div class="ui-table-card" style="margin-top:1.25rem">
        <div class="ui-table-title"><h2>{{ __('p8.on_roster_today') }}</h2><span class="ui-count">{{ $existing->count() }}</span></div>
        @if($existing->isEmpty())
            <x-ui.empty :text="__('p8.roster_empty_day')" icon="fa-clipboard-list" />
        @else
            <div class="ui-table-wrap">
                <table class="es-table">
                    <thead><tr>
                        <th class="col-fit col-sl">{{ __('kit.sl') }}</th>
                        <th>{{ __('p8.time') }}</th><th>{{ __('ui.room') }}</th><th>{{ __('ui.staff') }}</th><th>{{ __('ui.role') }}</th><th>{{ __('ui.status') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($existing as $e)
                            <tr>
                                <td class="col-fit col-sl" data-label="{{ __('kit.sl') }}">{{ $loop->iteration }}</td>
                                <td data-label="{{ __('p8.time') }}">{{ $e->timeLabel() }}@if($e->shift) <span class="ui-cell-sub">{{ $e->shift }}</span>@endif</td>
                                <td data-label="{{ __('ui.room') }}">{{ $e->classroom?->room_no ?: '—' }}</td>
                                <td data-label="{{ __('ui.staff') }}">{{ $e->teacher?->full_name ?? '—' }}</td>
                                <td data-label="{{ __('ui.role') }}">{{ __('p8.role_'.$e->role) }}</td>
                                <td data-label="{{ __('ui.status') }}"><x-ui.badge :status="$e->status" :label="__('p8.status_'.$e->status)" /></td>
                                <td class="ui-actions-cell" data-label="">
                                    <x-ui.row-actions :view="route('exam.duties.show', $e)" view-can="examination.view"
                                        :edit="route('exam.duties.edit', $e)" edit-can="examination.edit"
                                        :delete="route('exam.duties.destroy', $e)" delete-can="examination.delete" :name="($e->teacher?->full_name ?? '').' — '.$e->timeLabel()" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
@endsection
