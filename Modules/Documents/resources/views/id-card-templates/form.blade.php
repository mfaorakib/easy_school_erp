@extends('layouts.admin')
@section('title', __('ui.id_card_templates'))

@section('content')
@php
    $media = fn ($path) => $path ? \Modules\Documents\Services\DocumentService::media($path) : null;
    $pretty = fn (array $keys) => collect($keys)->mapWithKeys(fn ($f) => [$f => ucfirst(str_replace('_', ' ', $f))])->all();
@endphp
<x-ui.page-head :title="($template->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.id_card_templates')" :back="route('documents.idCardTemplates.index')" />

<x-form :action="$template->exists ? route('documents.idCardTemplates.update', $template) : route('documents.idCardTemplates.store')"
        :method="$template->exists ? 'PUT' : 'POST'" :model="$template" :files="true" :cancel="route('documents.idCardTemplates.index')">
    <x-form.section :title="__('ui.front_side')" />
    <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.select name="holder_type" :label="__('ui.holder_type')" required :blank="false"
                   :options="['student' => __('ui.students'), 'staff' => __('ui.staff')]"
                   :value="$template->holder_type ?: 'student'" col="3" />
    <x-form.select name="orientation" :label="__('ui.orientation')" required :blank="false"
                   :options="['portrait' => __('ui.portrait'), 'landscape' => __('ui.landscape')]"
                   :value="$template->orientation ?: 'portrait'" col="3" />
    <x-form.input name="title" :label="__('ui.heading')" maxlength="255" :hint="__('a9.defaults_school_name')" col="12" />
    <x-form.input type="color" name="background_color" :label="__('ui.background_color')" required
                  :value="$template->background_color ?: '#4f46e5'" col="6" />
    <x-form.input type="color" name="text_color" :label="__('ui.text_color')" required
                  :value="$template->text_color ?: '#ffffff'" col="6" />
    <x-form.file name="logo" :label="__('a9.logo')" accept="image/*" :current="$media($template->logo_path)" col="6" />
    <x-form.file name="background_image" :label="__('a9.background_image')" accept="image/*" :current="$media($template->background_image_path)" col="6" />
    <x-form.file name="signature" :label="__('ui.signature').' '.__('a9.image')" accept="image/*" :current="$media($template->signature_path)" col="6" />
    <x-form.input name="signature_label" :label="__('a9.signature_label')" maxlength="100" col="6" />
    <x-form.input name="footer_text" :label="__('a9.footer_text')" maxlength="255" />
    <x-form.checkbox-group name="fields[]" :label="__('ui.fields')" cols="4"
                           :options="$pretty(\Modules\Documents\Models\IdCardTemplate::AVAILABLE_FIELDS)"
                           :value="(array) $template->fields" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$template->exists ? $template->is_active : true" />

    <x-form.section :title="__('ui.back_side')" :description="__('a9.back_side_hint')" />
    <x-form.checkbox name="back_enabled" :label="__('ui.enable_back_side')" :checked="(bool) $template->back_enabled" />
    <x-form.input name="back_title" :label="__('ui.heading')" maxlength="255" :hint="__('a9.defaults_school_name')" />
    <x-form.input type="color" name="back_background_color" :label="__('ui.background_color')"
                  :value="$template->back_background_color ?: '#f8fafc'" col="6" />
    <x-form.input type="color" name="back_text_color" :label="__('ui.text_color')"
                  :value="$template->back_text_color ?: '#0f172a'" col="6" />
    <x-form.input name="back_footer_text" :label="__('a9.footer_text')" maxlength="255" />
    <x-form.checkbox-group name="back_fields[]" :label="__('ui.fields')" cols="4"
                           :options="$pretty(\Modules\Documents\Models\IdCardTemplate::AVAILABLE_BACK_FIELDS)"
                           :value="(array) $template->back_fields" />
    <x-form.textarea name="back_note" :label="__('a9.back_note')" rows="3" maxlength="1000" />
</x-form>
@endsection
