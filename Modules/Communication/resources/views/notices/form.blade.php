@extends('layouts.admin')
@section('title', __('ui.notice_board'))

@section('content')
<x-ui.page-head :title="($notice->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.notice_board')" :back="route('communication.notices.index')" />

<x-form :action="$notice->exists ? route('communication.notices.update', $notice) : route('communication.notices.store')"
        :method="$notice->exists ? 'PUT' : 'POST'" :model="$notice" :cancel="route('communication.notices.index')">
    <x-form.input name="title" :label="__('a9.title')" required maxlength="200" col="12" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="5" maxlength="10000" />
    <x-form.input type="date" name="notice_date" :label="__('a9.notice_date')" required min="2000-01-01" max="2100-12-31"
                  :value="old('notice_date', $notice->notice_date?->format('Y-m-d') ?: date('Y-m-d'))" col="6" />
    <x-form.input type="date" name="publish_date" :label="__('a9.publish_date')" min="2000-01-01" max="2100-12-31"
                  :hint="__('a9.publish_date_hint')" col="6" />
    <x-form.checkbox-group name="audiences[]" :label="__('ui.audience')" required cols="5"
                           :options="['all' => __('a9.aud_all'), 'admin' => __('a9.aud_admin'), 'teacher' => __('a9.aud_teacher'), 'student' => __('a9.aud_student'), 'parent' => __('a9.aud_parent')]"
                           :value="$notice->audiences ?? []" />
    <x-form.checkbox name="is_published" :label="__('ui.published')" :hint="__('a9.published_hint')"
                     :checked="$notice->exists ? $notice->is_published : true" />
</x-form>
@endsection
