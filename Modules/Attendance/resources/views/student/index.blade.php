@extends('layouts.admin')
@section('title', __('ui.student_attendance'))

@section('content')
<x-ui.page-head :title="__('ui.student_attendance')" />

{{-- Which class, section and day: a filter, so a GET form --}}
<x-form method="GET" :action="route('attendance.student.index')" :submit="__('ui.load')">
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" :value="$classId" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" :value="$sectionId" col="4" />
    <x-form.input type="date" name="date" :label="__('ui.date')" :value="$date" :min="now()->subYear()->toDateString()" :max="date('Y-m-d')" col="4" />
</x-form>

@if($classId && $sectionId)
@can('attendance.student.mark')
<x-form :action="route('attendance.student.store')" :card="false" :grid="false" :submit="__('ui.save')">
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
    <input type="hidden" name="date" value="{{ $date }}">

    @if($roster->isNotEmpty())
        <div style="margin-bottom:.75rem">
            <button type="button" class="btn btn-sm btn-ghost" data-att-all="P"><i class="fa-solid fa-check-double" aria-hidden="true"></i>{{ __('ui.present_all') }}</button>
        </div>
    @endif

    <x-ui.table :title="__('a2.attendance_for', ['date' => \Illuminate\Support\Carbon::parse($date)->format('d M Y')])" :empty="__('a2.no_live_students')">
        <x-slot:head>
            <th>{{ __('a2.roll') }}</th>
            <th>{{ __('ui.name') }}</th>
            <th>{{ __('ui.status') }}</th>
            <th>{{ __('a2.note') }}</th>
        </x-slot:head>
        @foreach($roster as $row)
            <x-ui.tr :loop="$loop" :id="$row['student']->id" :trashed="false">
                <td>{{ $row['roll_no'] ?? '—' }}</td>
                <td><div class="ui-cell-title">{{ $row['student']->full_name }}</div></td>
                <td>
                    <x-form.select name="status[{{ $row['student']->id }}]" :aria-label="__('ui.status')" :blank="false" data-att
                                   :value="$row['status'] ?? 'P'"
                                   :options="collect($statuses)->mapWithKeys(fn ($st) => [$st->value => $st->label()])" />
                </td>
                <td><x-form.input name="note[{{ $row['student']->id }}]" :aria-label="__('a2.note')" maxlength="255" :value="$row['note']" placeholder="—" /></td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</x-form>
@else
<x-ui.table :title="__('a2.attendance_for', ['date' => \Illuminate\Support\Carbon::parse($date)->format('d M Y')])" :empty="__('a2.no_live_students')">
    <x-slot:head>
        <th>{{ __('a2.roll') }}</th><th>{{ __('ui.name') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('a2.note') }}</th>
    </x-slot:head>
    @foreach($roster as $row)
        <x-ui.tr :loop="$loop" :id="$row['student']->id" :trashed="false">
            <td>{{ $row['roll_no'] ?? '—' }}</td>
            <td>{{ $row['student']->full_name }}</td>
            <td>{{ collect($statuses)->first(fn ($st) => $st->value === $row['status'])?->label() ?? '—' }}</td>
            <td>{{ $row['note'] ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endcan
@endif

@push('scripts')
<script>
if (!window.__esAttAll) {
window.__esAttAll = true;
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-att-all]');
    if (!btn) return;
    document.querySelectorAll('select[data-att]').forEach(function (s) {
        s.value = btn.getAttribute('data-att-all');
        s.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
}
</script>
@endpush
@endsection
