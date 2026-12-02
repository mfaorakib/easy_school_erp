@extends('layouts.admin')
@section('title', __('ui.class_teacher'))

@section('content')
<x-ui.page-head :title="($assignment->schoolClass?->name ?? '—').' — '.($assignment->section?->name ?? '—')" :subtitle="__('ui.class_teacher')" :back="route('academic.class-teachers.index')">
    @can('academic.edit')
        <a href="{{ route('academic.class-teachers.edit', $assignment) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.class') }}</dt><dd>{{ $assignment->schoolClass?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.section') }}</dt><dd>{{ $assignment->section?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$assignment->is_active ? 'active' : 'inactive'" :label="$assignment->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div class="is-wide"><dt>{{ __('a1.teachers') }}</dt><dd>@forelse($assignment->teachers as $t)<x-ui.badge tone="info" :label="$t->full_name ?? $t->user?->name ?? '#'.$t->id" /> @empty — @endforelse</dd></div>
</x-ui.detail>
@endsection
