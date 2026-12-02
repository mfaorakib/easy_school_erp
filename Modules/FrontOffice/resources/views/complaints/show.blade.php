@extends('layouts.admin')
@section('title', __('ui.complaints'))

@section('content')
<x-ui.page-head :title="$complaint->complainant_name" :subtitle="__('ui.complaints')" :back="route('frontoffice.complaints.index')">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.complaints.edit', $complaint) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a8.complainant') => $complaint->complainant_name,
    __('ui.mobile') => $complaint->phone,
    __('ui.type') => $complaint->type?->name,
    __('ui.source') => $complaint->source,
    __('ui.date') => $complaint->complaint_date?->format('d M Y'),
    __('ui.assigned_to') => $complaint->assignee?->displayName(),
    __('ui.status') => __('ui.'.$complaint->status),
]">
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $complaint->description ?: '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.action_taken') }}</dt><dd>{{ $complaint->action_taken ?: '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('a8.attachment') }}</dt><dd>
        @if($complaint->attachment_path)
            <a href="{{ $complaint->attachmentUrl() }}" target="_blank" rel="noopener" class="btn btn-sm btn-ghost"><i class="fa-solid fa-paperclip" aria-hidden="true"></i>{{ __('kit.current_file') }}</a>
        @else — @endif
    </dd></div>
</x-ui.detail>
@endsection
