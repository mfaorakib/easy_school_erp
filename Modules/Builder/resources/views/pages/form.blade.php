@extends('layouts.admin')
@section('title', __('ui.pages'))

@section('content')
<x-ui.page-head :title="($page->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.pages')" :back="route('builder.pages.index')" />

<x-form :action="$page->exists ? route('builder.pages.update', $page) : route('builder.pages.store')"
        :method="$page->exists ? 'PUT' : 'POST'" :model="$page" :cancel="route('builder.pages.index')">
    <x-form.input name="title" :label="__('ui.page_title')" required maxlength="200" col="8" />
    <x-form.input name="slug" :label="__('ui.slug')" maxlength="150" col="4"
                  :hint="$page->exists ? __('a10.slug_keep_hint') : __('a10.slug_auto_hint')" />
    <x-form.textarea name="meta_description" :label="__('a10.meta_description')" rows="3" maxlength="255" />
    <x-form.checkbox name="is_published" :label="__('ui.published')" :hint="__('a10.published_hint')" :checked="$page->exists ? $page->is_published : true" />
</x-form>
@endsection
