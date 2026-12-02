@extends('layouts.admin')
@section('title', __('ui.contents'))

@section('content')
<x-ui.page-head :title="($content->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.contents')" :back="route('downloadcenter.contents.index')" />

<x-form :action="$content->exists ? route('downloadcenter.contents.update', $content) : route('downloadcenter.contents.store')"
        :method="$content->exists ? 'PUT' : 'POST'" :model="$content" :files="true" :cancel="route('downloadcenter.contents.index')">
    <x-form.input name="title" :label="__('a9.title')" required maxlength="200" col="8" />
    <x-form.select name="content_type_id" :label="__('ui.type')" :options="$types" col="4" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="3" maxlength="5000" />

    <x-form.section :title="__('a9.who_sees_it')" :description="__('a9.who_sees_it_hint')" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" :placeholder="__('a9.any')" col="6" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" :placeholder="__('a9.any')" col="6" />
    <x-form.checkbox-group name="audiences[]" :label="__('ui.audience')" cols="5"
                           :hint="__('a9.audience_hint')"
                           :options="['all' => __('a9.aud_all'), 'admin' => __('a9.aud_admin'), 'teacher' => __('a9.aud_teacher'), 'student' => __('a9.aud_student'), 'parent' => __('a9.aud_parent')]"
                           :value="$content->audiences ?? []" />

    <x-form.section :title="__('a9.what_to_share')" :description="__('a9.what_to_share_hint')" />
    <x-form.file name="file" :label="__('ui.file')" :current="$content->hasFile() ? $content->link() : null"
                 :hint="__('a9.file_hint')" col="6" />
    <x-form.input type="url" name="external_url" :label="__('a9.external_url')" maxlength="255" placeholder="https://" col="6" />

    <x-form.input type="date" name="publish_date" :label="__('a9.publish_date')" min="2000-01-01" max="2100-12-31"
                  :hint="__('a9.publish_date_hint')" col="6" />
    <x-form.checkbox name="is_published" :label="__('ui.published')" :hint="__('a9.published_hint')"
                     :checked="$content->exists ? $content->is_published : true" col="6" />
</x-form>
@endsection
