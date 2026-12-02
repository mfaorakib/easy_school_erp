@extends('layouts.admin')
@section('title', __('a5.lesson_topics'))

@section('content')
@php($back = route('lesson.topics.index', ['lesson_id' => $lesson->id]))
<x-ui.page-head :title="($topic->exists ? __('ui.edit') : __('ui.add')).' — '.__('a5.topic')" :subtitle="$lesson->title" :back="$back" />

<x-form :action="$topic->exists ? route('lesson.topics.update', $topic) : route('lesson.topics.store')"
        :method="$topic->exists ? 'PUT' : 'POST'" :model="$topic" :cancel="$back">
    <input type="hidden" name="lesson_id" value="{{ $lesson->id }}">
    <x-form.input name="title" :label="__('a5.topic_title')" required maxlength="200" />
</x-form>
@endsection
