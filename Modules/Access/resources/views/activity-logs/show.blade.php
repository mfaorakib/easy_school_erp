@extends('layouts.admin')
@section('title', __('ui.activity_log'))

@section('content')
<x-ui.page-head :title="$log->action" :subtitle="__('ui.activity_log')" :back="route('access.activity-logs.index')" />

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('ui.date') }}</dt><dd>{{ $log->created_at?->format('Y-m-d H:i:s') }}</dd></div>
        <div><dt>{{ __('ui.user') }}</dt><dd>{{ $log->causer_name ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.action') }}</dt><dd>{{ $log->action }}</dd></div>
        <div><dt>IP</dt><dd>{{ $log->ip_address ?: '—' }}</dd></div>
        <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $log->description }}</dd></div>
        @if($log->subject_type)
            <div class="is-wide"><dt>{{ __('a11.subject') }}</dt><dd>{{ class_basename($log->subject_type) }} #{{ $log->subject_id }}</dd></div>
        @endif
        @if(! empty($log->properties))
            <div class="is-wide"><dt>{{ __('a11.details') }}</dt><dd><pre style="margin:0;white-space:pre-wrap;font-size:.8rem;font-weight:400">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></dd></div>
        @endif
    </dl>
</div>
@endsection
