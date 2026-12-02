@extends('layouts.admin')
@section('title', __('bc.templates_title'))

@section('content')
<x-ui.page-head :title="$template->name" :subtitle="__('bc.templates_title')" :back="route('communication.templates.index')">
    @if(! $template->trashed())
        <a href="{{ route('communication.broadcasts.create', ['template' => $template->id]) }}" class="btn"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>{{ __('bc.use_template') }}</a>
        @can('communication.notices')
            <a href="{{ route('communication.templates.edit', $template) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
</x-ui.page-head>

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('ui.name') }}</dt><dd>{{ $template->name }}</dd></div>
        <div><dt>{{ __('bc.category') }}</dt><dd>{{ $categories[$template->category] ?? $template->category }}</dd></div>
        <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$template->is_active ? 'active' : 'inactive'" /></dd></div>
        <div class="is-wide"><dt>{{ __('bc.msg_title') }}</dt><dd>{{ $template->title }}</dd></div>
        <div class="is-wide"><dt>{{ __('bc.msg_body') }}</dt><dd style="white-space:pre-line">{{ $template->body }}</dd></div>
    </dl>
</div>
@endsection
