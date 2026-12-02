@extends('layouts.admin')
@section('title', __('ui.question_groups'))

@section('content')
<x-ui.page-head :title="($group->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.question_groups')" :back="route('onlineexam.groups.index')" />

<x-form :action="$group->exists ? route('onlineexam.groups.update', $group) : route('onlineexam.groups.store')"
        :method="$group->exists ? 'PUT' : 'POST'" :model="$group" :cancel="route('onlineexam.groups.index')">
    <x-form.input name="title" :label="__('ui.name')" required maxlength="200" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$group->exists ? $group->is_active : true" col="4" />
</x-form>
@endsection
