@extends('layouts.admin')
@section('title', __('ui.classrooms'))

@section('content')
<x-ui.page-head :title="$classroom->room_no" :subtitle="__('ui.classrooms')" :back="route('timetable.classrooms.index')">
    @can('timetable.edit')
        <a href="{{ route('timetable.classrooms.edit', $classroom) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.room_no') }}</dt><dd>{{ $classroom->room_no }}</dd></div>
    <div><dt>{{ __('ui.capacity') }}</dt><dd>{{ $classroom->capacity ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$classroom->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>
@endsection
