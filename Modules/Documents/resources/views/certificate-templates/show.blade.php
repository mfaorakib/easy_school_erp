@extends('layouts.admin')
@section('title', __('ui.certificate_templates'))

@section('content')
<x-ui.page-head :title="$template->name" :subtitle="__('ui.certificate_templates')" :back="route('documents.certificateTemplates.index')">
    @can('documents.templates.edit')
        <a href="{{ route('documents.certificateTemplates.edit', $template) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $template->name,
    __('ui.heading') => $template->heading,
    __('ui.holder_type') => match($template->holder_type) { 'student' => __('ui.students'), 'staff' => __('ui.staff'), default => __('ui.general') },
    __('ui.orientation') => $template->orientation === 'landscape' ? __('ui.landscape') : __('ui.portrait'),
    __('a9.doc_prefix') => $template->document_prefix,
    __('a9.accent_color') => $template->accent_color,
    __('a9.left_signature_label') => $template->signature_left_label,
    __('a9.right_signature_label') => $template->signature_right_label,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$template->is_active ? 'active' : 'inactive'" :label="$template->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div class="is-wide"><dt>{{ __('ui.body') }}</dt><dd style="white-space:pre-line">{{ strip_tags((string) $template->body) ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
