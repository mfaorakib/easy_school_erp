@extends('layouts.admin')
@section('title', $group->exists ? $group->name : __('ui.new_group'))

@section('content')
<x-ui.page-head :title="$group->exists ? __('ui.edit').' — '.$group->name : __('ui.new_group')" :back="route('chat.groups.index')" />

<x-form :action="$group->exists ? route('chat.groups.update', $group) : route('chat.groups.store')"
        :method="$group->exists ? 'PUT' : 'POST'" :model="$group" :cancel="route('chat.groups.index')"
        :submit="$group->exists ? __('ui.update') : __('ui.create')">
    <x-form.input name="name" :label="__('ui.group_name')" required maxlength="255" col="6" />
    <x-form.input name="description" :label="__('ui.description')" maxlength="500" col="6" />
    <x-form.radio name="type" :label="__('ui.group_type')" required
                  :options="['open' => __('ui.open_group'), 'admin_only' => __('ui.admin_only')]"
                  :value="$group->type ?: 'open'" />
    <x-form.select name="class_id" :label="__('ui.classes')" :options="$classes" col="4" />
    <x-form.select name="section_id" :label="__('ui.sections')" :options="$sections" col="4" />
    <x-form.select name="subject_id" :label="__('ui.subjects')" :options="$subjects" col="4" />

    @unless($group->exists)
        {{-- ~350 people: a checkbox list with a filter box and Select all (members of an existing group are managed on its Members page). --}}
        <x-form.checkbox-group name="members[]" :label="__('ui.members')" :options="$people" cols="3"
                               :hint="__('a9.members_hint')" :filter="true" :value="[]" />
    @endunless
</x-form>
@endsection
