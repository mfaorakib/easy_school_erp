@php
    $room = $rooms[0] ?? null;
    $classroom = $room['classroom'] ?? null;
    $title = __('ui.seat_plan').' — '.$exam->name.($classroom ? ' — '.__('ui.room').' '.$classroom->room_no : '');
@endphp
@extends('printing::print.layout', ['title' => $title])

@section('print-styles')
@include('printing::seat_plan.styles')
@endsection

@section('documents')
@if(!$plan || !$room)
    <p style="text-align:center;color:#64748b;padding:40px">{{ __('ui.no_seat_plan') }}</p>
@else
    @include('printing::seat_plan.sheet', ['exam' => $exam, 'room' => $room, 'last' => true])
@endif
@endsection
