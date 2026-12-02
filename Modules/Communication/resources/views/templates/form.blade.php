@extends('layouts.admin')
@section('title', __('bc.templates_title'))

@section('content')
<x-ui.page-head :title="($template->exists ? __('ui.edit') : __('ui.add')).' — '.__('bc.templates_title')" :back="route('communication.templates.index')" />

<x-form :action="$template->exists ? route('communication.templates.update', $template) : route('communication.templates.store')"
        :method="$template->exists ? 'PUT' : 'POST'" :model="$template" :cancel="route('communication.templates.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="120" col="6" :hint="__('bc.template_name_hint')" />
    <x-form.select name="category" :label="__('bc.category')" :options="$categories" required col="6" :blank="false" />
    <x-form.input name="title" :label="__('bc.msg_title')" required maxlength="120" />
    <x-form.textarea name="body" :label="__('bc.msg_body')" required rows="4" maxlength="500" :hint="__('bc.placeholder_hint')" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$template->is_active ?? true" />
</x-form>
@endsection
