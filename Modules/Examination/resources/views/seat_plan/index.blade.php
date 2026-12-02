@extends('layouts.admin')
@section('title', __('ui.seat_plan'))

@section('content')
<x-ui.page-head :title="__('ui.seat_plan')" />

@can('examination.create')
<x-form :action="route('exam.seat_plan.generate')" :submit="__('ui.generate')">
    <x-form.select name="exam_id" :label="__('ui.exam')" :options="$exams->pluck('name', 'id')" required col="6" />
    <x-form.select name="seats_per_bench" :label="__('ui.seats_per_bench')" :options="[1 => '1', 2 => '2']" :value="1" :blank="false" col="6" />
    <x-form.checkbox name="mix_classes" :label="__('ui.mix_classes')" :checked="true" :unchecked="null" />
    <x-form.checkbox-group name="classroom_ids[]" :label="__('ui.select_rooms')" required
        :options="$classrooms->mapWithKeys(fn ($c) => [$c->id => $c->room_no.' ('.__('a5.capacity_short').' '.$c->capacity.')'])"
        :value="$classrooms->pluck('id')->all()" cols="4" />
</x-form>
@endcan

<x-ui.table :paginator="$examList" search>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($examList as $exam)
        <x-ui.tr :loop="$loop" :row="$exam">
            <td><div class="ui-cell-title">{{ $exam->name }}</div></td>
            <td>
                @if($plans->has($exam->id))
                    <x-ui.badge tone="success">{{ __('a5.generated') }}</x-ui.badge>
                @else
                    <x-ui.badge tone="muted">{{ __('a5.not_generated') }}</x-ui.badge>
                @endif
            </td>
            <td class="ui-actions-cell">
                {{-- Delete here clears the generated plan (it is derived data and is regenerated, not trashed). --}}
                <x-ui.row-actions
                    :view="route('exam.seat_plan.show', $exam)" view-can="examination.view"
                    :delete="$plans->has($exam->id) ? route('exam.seat_plan.destroy', $exam) : null" delete-can="examination.delete"
                    :name="$exam->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
