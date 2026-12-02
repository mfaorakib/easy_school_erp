@extends('layouts.admin')
@section('title', __('ui.seat_plan'))

@section('content')
<x-ui.page-head :title="__('ui.seat_plan').' — '.$exam->name" :back="route('exam.seat_plan.index')">
    @if($plan)
        <a href="{{ route('printing.seat_plan.all', $exam) }}" class="btn" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print_all_rooms') }}</a>
        @can('examination.delete')
            <form method="POST" action="{{ route('exam.seat_plan.destroy', $exam) }}" data-confirm="{{ __('kit.confirm_delete', ['name' => $exam->name]) }}" data-confirm-ok="{{ __('ui.delete') }}">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash" aria-hidden="true"></i>{{ __('ui.delete') }}</button>
            </form>
        @endcan
    @endif
</x-ui.page-head>

@if(! $plan)
    <div class="card">
        <x-ui.empty :text="__('ui.no_seat_plan')">
            <a href="{{ route('exam.seat_plan.index') }}" class="btn"><i class="fa-solid fa-gears" aria-hidden="true"></i>{{ __('ui.generate') }}</a>
        </x-ui.empty>
    </div>
@else
    <x-ui.detail :items="[
        __('ui.seats_per_bench') => $plan->seats_per_bench,
        __('ui.mix_classes') => $plan->mix_classes ? __('a5.yes') : __('a5.no'),
        __('a5.seated') => $plan->assignments()->count(),
        __('a5.rooms') => count($rooms),
    ]" />

    @foreach($rooms as $room)
        <div style="margin-top:1rem">
        <x-ui.table :title="__('ui.classroom').': '.$room['classroom']?->room_no">
            <x-slot:toolbar>
                <a href="{{ route('printing.seat_plan.room', [$exam, $room['classroom']]) }}" class="btn btn-sm btn-ghost" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a5.print') }}</a>
            </x-slot:toolbar>
            <x-slot:head>
                <th>{{ __('ui.bench') }}</th>
                <th>{{ __('ui.seat') }}</th>
                <th>{{ __('ui.roll') }}</th>
                <th>{{ __('ui.name') }}</th>
                <th>{{ __('a5.class_section') }}</th>
            </x-slot:head>
            @foreach($room['assignments'] as $a)
                <x-ui.tr :loop="$loop" :id="$a->id" :trashed="false">
                    <td>{{ $a->bench_no }}</td>
                    <td>{{ $a->seat_no }}</td>
                    <td>{{ $a->roll_no }}</td>
                    <td>{{ $a->student->full_name ?? '—' }}</td>
                    <td>{{ optional($a->schoolClass)->name }} - {{ optional($a->section)->name }}</td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
        </div>
    @endforeach
@endif
@endsection
