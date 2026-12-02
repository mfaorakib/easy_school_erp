@extends('layouts.admin')
@section('title', __('ui.id_card_templates'))

@section('content')
@php $label = fn ($f) => ucfirst(str_replace('_', ' ', $f)); @endphp
<x-ui.page-head :title="$template->name" :subtitle="__('ui.id_card_templates')" :back="route('documents.idCardTemplates.index')">
    @can('documents.templates.edit')
        <a href="{{ route('documents.idCardTemplates.edit', $template) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $template->name,
    __('ui.heading') => $template->title,
    __('ui.holder_type') => $template->holder_type === 'student' ? __('ui.students') : __('ui.staff'),
    __('ui.orientation') => $template->orientation === 'portrait' ? __('ui.portrait') : __('ui.landscape'),
    __('ui.background_color') => $template->background_color,
    __('ui.text_color') => $template->text_color,
    __('a9.footer_text') => $template->footer_text,
    __('a9.signature_label') => $template->signature_label,
    __('ui.fields').' ('.__('ui.front_side').')' => collect($template->fields ?? [])->map($label)->implode(', '),
    __('ui.fields').' ('.__('ui.back_side').')' => $template->back_enabled ? collect($template->back_fields ?? [])->map($label)->implode(', ') : __('a9.back_off'),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$template->is_active ? 'active' : 'inactive'" :label="$template->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
