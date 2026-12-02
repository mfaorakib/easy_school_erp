@extends('layouts.admin')
@section('title', __('ui.staff_attendance'))

@section('content')
<x-ui.page-head :title="__('ui.staff_attendance')" />

{{-- Which day: a filter, so a GET form --}}
<x-form method="GET" :action="route('attendance.staff.index')" :submit="__('ui.load')">
    <x-form.input type="date" name="date" :label="__('ui.date')" :value="$date" :min="now()->subYear()->toDateString()" :max="date('Y-m-d')" col="4" />
</x-form>

@can('attendance.staff.mark')
<x-form :action="route('attendance.staff.store')" :card="false" :grid="false" :submit="__('ui.save')">
    <input type="hidden" name="date" value="{{ $date }}">

    @if($roster->isNotEmpty())
        <div style="margin-bottom:.75rem">
            <button type="button" class="btn btn-sm btn-ghost" data-att-all="P"><i class="fa-solid fa-check-double" aria-hidden="true"></i>{{ __('ui.present_all') }}</button>
        </div>
    @endif

    <x-ui.table :title="__('a2.attendance_for', ['date' => \Illuminate\Support\Carbon::parse($date)->format('d M Y')])">
        <x-slot:head>
            <th>{{ __('ui.name') }}</th>
            <th>{{ __('a2.role') }}</th>
            <th>{{ __('ui.status') }}</th>
            <th>{{ __('a2.note') }}</th>
        </x-slot:head>
        @foreach($roster as $row)
            <x-ui.tr :loop="$loop" :id="$row['staff']->id" :trashed="false">
                <td><div class="ui-cell-title">{{ $row['staff']->displayName() }}</div></td>
                <td><x-ui.badge tone="info" :label="$row['staff']->user?->getRoleNames()->first() ?? '—'" /></td>
                <td>
                    <x-form.select name="status[{{ $row['staff']->id }}]" :aria-label="__('ui.status')" :blank="false" data-att
                                   :value="$row['status'] ?? 'P'"
                                   :options="collect($statuses)->mapWithKeys(fn ($st) => [$st->value => $st->label()])" />
                </td>
                <td><x-form.input name="note[{{ $row['staff']->id }}]" :aria-label="__('a2.note')" maxlength="255" :value="$row['note']" placeholder="—" /></td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
</x-form>
@else
<x-ui.table :title="__('a2.attendance_for', ['date' => \Illuminate\Support\Carbon::parse($date)->format('d M Y')])">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th><th>{{ __('a2.role') }}</th><th>{{ __('ui.status') }}</th><th>{{ __('a2.note') }}</th>
    </x-slot:head>
    @foreach($roster as $row)
        <x-ui.tr :loop="$loop" :id="$row['staff']->id" :trashed="false">
            <td>{{ $row['staff']->displayName() }}</td>
            <td>{{ $row['staff']->user?->getRoleNames()->first() ?? '—' }}</td>
            <td>{{ collect($statuses)->first(fn ($st) => $st->value === $row['status'])?->label() ?? '—' }}</td>
            <td>{{ $row['note'] ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endcan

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
