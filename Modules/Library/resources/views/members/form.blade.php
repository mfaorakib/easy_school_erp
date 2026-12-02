@extends('layouts.admin')
@section('title', __('ui.library_members'))

@section('content')
<x-ui.page-head :title="($member->exists ? __('ui.edit').' — '.($member->user?->name ?? $member->member_no) : __('ui.add').' — '.__('ui.library_members'))" :back="route('library.members.index')" />

<x-form :action="$member->exists ? route('library.members.update', $member) : route('library.members.store')"
        :method="$member->exists ? 'PUT' : 'POST'" :model="$member" :cancel="route('library.members.index')">
    @if($member->exists)
        <x-form.radio name="type" :label="__('ui.type')" :options="['student' => __('a7.student'), 'staff' => __('a7.staff')]" col="6" />
        <x-form.input name="joined_on" :label="__('a7.joined_on')" type="date" min="2000-01-01" :max="now()->toDateString()" col="6" />
        <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a7.member_active_hint')" />
    @else
        <x-form.select name="user_id" :label="__('ui.user')" :options="$users" required :placeholder="__('a7.pick_user')" :hint="__('a7.member_type_auto')" />
    @endif
</x-form>
@endsection
