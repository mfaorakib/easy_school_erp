@extends('printing::print.layout', ['title' => __('ui.seat_plan').' — '.$exam->name])

@section('print-styles')
@include('printing::seat_plan.styles')
@endsection

@section('documents')
@if(!$plan)
    <p style="text-align:center;color:#64748b;padding:40px">{{ __('ui.no_seat_plan') }}</p>
@else
    @foreach($rooms as $room)
        @include('printing::seat_plan.sheet', ['exam' => $exam, 'room' => $room, 'last' => $loop->last])
    @endforeach
@endif
@endsection
