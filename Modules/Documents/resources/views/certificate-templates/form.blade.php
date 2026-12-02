@extends('layouts.admin')
@section('title', __('ui.certificate_templates'))

@section('content')
@php
    $media = fn ($path) => $path ? \Modules\Documents\Services\DocumentService::media($path) : null;
    $tag = fn ($key) => '{'.'{'.$key.'}'.'}';
@endphp
<x-ui.page-head :title="($template->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.certificate_templates')" :back="route('documents.certificateTemplates.index')" />

<x-form :action="$template->exists ? route('documents.certificateTemplates.update', $template) : route('documents.certificateTemplates.store')"
        :method="$template->exists ? 'PUT' : 'POST'" :model="$template" :files="true" :cancel="route('documents.certificateTemplates.index')">
    <input type="hidden" name="template_id" value="{{ $template->id }}">

    <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.select name="holder_type" :label="__('ui.holder_type')" required :blank="false"
                   :options="['student' => __('ui.students'), 'staff' => __('ui.staff'), 'general' => __('ui.general')]"
                   :value="$template->holder_type ?: 'student'" col="3" />
    <x-form.select name="orientation" :label="__('ui.orientation')" required :blank="false"
                   :options="['landscape' => __('ui.landscape'), 'portrait' => __('ui.portrait')]"
                   :value="$template->orientation ?: 'landscape'" col="3" />
    <x-form.input name="heading" :label="__('ui.heading')" maxlength="255" col="8" />
    <x-form.input name="document_prefix" :label="__('a9.doc_prefix')" maxlength="20" placeholder="TC, EXP" col="4"
                  :hint="__('a9.doc_prefix_hint', ['tag' => $tag('document_no')])" />

    <x-form.section :title="__('a9.look')" />
    <x-form.input type="color" name="accent_color" :label="__('a9.accent_color')" :hint="__('a9.accent_hint')"
                  :value="$template->accent_color ?: '#b9942f'" col="4" />
    <x-form.select name="font_family" :label="__('a9.font_style')" :blank="false"
                   :options="['serif' => __('a9.font_serif'), 'elegant' => __('a9.font_elegant'), 'sans' => __('a9.font_sans')]"
                   :value="$template->font_family ?: 'serif'" col="4" />
    <x-form.select name="border_style" :label="__('a9.border_style')" :blank="false"
                   :options="['classic' => __('a9.border_classic'), 'simple' => __('a9.border_simple'), 'none' => __('a9.border_none')]"
                   :value="$template->border_style ?: 'classic'" col="4" />

    <x-form.section :title="__('ui.body')" :description="__('a9.body_hint')" />
    <x-form.textarea name="body" :label="__('ui.body')" rows="8" maxlength="20000" />
    <div class="es-field col-12">
        <span class="es-label">{{ __('ui.placeholders') }}</span>
        <div>
            @foreach($placeholders as $p)
                <x-ui.badge tone="info" style="margin:.15rem" :label="$tag($p['key']).' — '.$p['label']" />
            @endforeach
        </div>
    </div>

    <x-form.section :title="__('a9.artwork')" />
    <x-form.file name="header_image" :label="__('a9.header_image')" accept="image/*" :current="$media($template->header_image_path)" col="6" />
    <x-form.file name="background_image" :label="__('a9.background_image')" accept="image/*" :current="$media($template->background_image_path)" col="6" />
    <x-form.file name="signature_left" :label="__('a9.left_signature')" accept="image/*" :current="$media($template->signature_left_path)" col="6" />
    <x-form.input name="signature_left_label" :label="__('a9.left_signature_label')" maxlength="100" col="6" />
    <x-form.file name="signature_right" :label="__('a9.right_signature')" accept="image/*" :current="$media($template->signature_right_path)" col="6" />
    <x-form.input name="signature_right_label" :label="__('a9.right_signature_label')" maxlength="100" col="6" />

    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$template->exists ? $template->is_active : true" />

    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('documents.certificateTemplates.preview') }}" formtarget="certPreviewFrame" formnovalidate>
            <i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}
        </button>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('documents.certificateTemplates.preview') }}" formtarget="_blank" formnovalidate>
            <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> {{ __('a9.open_new_tab') }}
        </button>
    </x-slot:actions>
</x-form>

<div class="card" style="padding:0;overflow:hidden">
    <div style="padding:.8rem 1rem;border-bottom:1px solid var(--border)">
        <strong><i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}</strong>
        <small style="color:var(--muted)"> — {{ __('a9.preview_hint') }}</small>
    </div>
    <iframe name="certPreviewFrame" src="about:blank" title="{{ __('ui.preview') }}" style="width:100%;height:70vh;border:0;display:block;background:var(--surface-2)"></iframe>
</div>
@endsection
