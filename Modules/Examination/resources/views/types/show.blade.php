@extends('layouts.admin')
@section('title', __('ui.exam_types'))

@section('content')
<x-ui.page-head :title="$type->name" :subtitle="__('ui.exam_types')" :back="route('exam.types.index')">
    @can('examination.edit')
        <a href="{{ route('exam.types.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $type->name }}</dd></div>
    <div><dt>{{ __('ui.exams') }}</dt><dd>{{ $type->exams_count }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>
@endsection
