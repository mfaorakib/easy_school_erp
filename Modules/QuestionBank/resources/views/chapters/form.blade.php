@extends('layouts.admin')
@section('title', __('ui.qb_chapters'))

@section('content')
<x-ui.page-head :title="($chapter->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.qb_chapters')" :back="route('qb.chapters.index')" />

<x-form :action="$chapter->exists ? route('qb.chapters.update', $chapter) : route('qb.chapters.store')"
        :method="$chapter->exists ? 'PUT' : 'POST'" :model="$chapter" :cancel="route('qb.chapters.index')">
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" required col="6" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" required col="6" />
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" />
</x-form>
@endsection
