@extends('layouts.admin')
@section('title', __('ui.classes'))

@section('content')
<x-ui.page-head :title="$class->name" :subtitle="__('ui.classes')" :back="route('academic.classes.index')">
    @can('academic.edit')
        <a href="{{ route('academic.classes.edit', $class) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $class->name }}</dd></div>
    <div><dt>{{ __('ui.pass_mark') }}</dt><dd>{{ $class->pass_mark ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.position') }}</dt><dd>{{ $class->position }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$class->is_active ? 'active' : 'inactive'" :label="$class->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('ui.total_students') }}</dt><dd>{{ $students }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.sections') }}</dt><dd>@forelse($class->sections as $s)<x-ui.badge tone="muted" :label="$s->name" /> @empty — @endforelse</dd></div>
</x-ui.detail>
@endsection
