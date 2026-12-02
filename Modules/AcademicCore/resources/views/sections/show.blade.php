@extends('layouts.admin')
@section('title', __('ui.sections'))

@section('content')
<x-ui.page-head :title="$section->name" :subtitle="__('ui.sections')" :back="route('academic.sections.index')">
    @can('academic.edit')
        <a href="{{ route('academic.sections.edit', $section) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $section->name }}</dd></div>
    <div><dt>{{ __('ui.capacity') }}</dt><dd>{{ $section->capacity ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$section->is_active ? 'active' : 'inactive'" :label="$section->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('ui.total_students') }}</dt><dd>{{ $students }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.classes') }}</dt><dd>@forelse($section->classes as $c)<x-ui.badge tone="muted" :label="$c->name" /> @empty — @endforelse</dd></div>
</x-ui.detail>
@endsection
