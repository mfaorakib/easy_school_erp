@extends('layouts.admin')
@section('title', __('ui.document_types'))

@section('content')
<x-ui.page-head :title="$documentType->name" :subtitle="__('ui.document_types')" :back="route('academic.document-types.index')">
    @can('academic.edit')
        <a href="{{ route('academic.document-types.edit', $documentType) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $documentType->name }}</dd></div>
    <div><dt>{{ __('ui.required') }}</dt><dd>{{ $documentType->is_required ? __('ui.required') : __('ui.optional') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$documentType->is_active ? 'active' : 'inactive'" :label="$documentType->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('a1.sort_order') }}</dt><dd>{{ $documentType->sort_order }}</dd></div>
</x-ui.detail>
@endsection
