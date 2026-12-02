@extends('layouts.admin')
@section('title', __('ui.users'))

@section('content')
@php
    $isEdit = $user->exists;
    $isMe = $isEdit && $user->is(auth()->user());
    $lockedRoles = array_values(array_diff($heldRoles, array_keys($roleOptions)));   // held, but not the editor's to change
@endphp
<x-ui.page-head :title="($isEdit ? __('ui.edit') : __('ui.add')).' — '.__('ui.users')" :subtitle="$isEdit ? $user->name : null" :back="$isEdit ? route('access.users.show', $user) : route('access.users.index')" />

@if(! $isEdit)
    {{-- Create: details, first password and (optionally) roles in one go. --}}
    <x-form :action="route('access.users.store')" :model="$user" :cancel="route('access.users.index')">
        <x-form.section :title="__('a11.account')" :description="__('a11.account_hint')" />
        <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
        <x-form.input name="username" :label="__('ui.username')" maxlength="60" autocomplete="off" col="6" />
        <x-form.input type="email" name="email" :label="__('ui.email')" maxlength="255" autocomplete="off" col="6" />
        <x-form.input type="tel" name="phone" :label="__('ui.phone')" maxlength="16" inputmode="tel" col="6" />
        <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a11.active_hint')" :checked="true" />

        <x-form.section :title="__('a11.password')" />
        <x-form.input type="password" name="password" :label="__('ui.new_password')" required minlength="8" maxlength="100" autocomplete="new-password" :hint="__('a11.password_rules')" col="6" />
        <x-form.input type="password" name="password_confirmation" :label="__('ui.confirm_password')" required minlength="8" maxlength="100" autocomplete="new-password" col="6" />

        @can('users.assign_role')
            <x-form.section :title="__('ui.roles')" :description="__('a11.roles_hint')" />
            <x-form.checkbox-group name="roles[]" :options="$roleOptions" :value="[]" cols="3" />
        @endcan
    </x-form>
@else
    {{-- Edit: three independent actions, each on its own permission. --}}
    @can('users.edit')
        <x-form :action="route('access.users.update', $user)" method="PUT" :model="$user" :cancel="route('access.users.show', $user)">
            <x-form.section :title="__('a11.account')" />
            <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
            <x-form.input name="username" :label="__('ui.username')" maxlength="60" autocomplete="off" col="6" />
            <x-form.input type="email" name="email" :label="__('ui.email')" maxlength="255" autocomplete="off" col="6" />
            <x-form.input type="tel" name="phone" :label="__('ui.phone')" maxlength="16" inputmode="tel" col="6" />
            @unless($isMe)
                <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a11.active_hint')" />
            @endunless
        </x-form>
    @endcan

    @can('users.assign_role')
        @if($isMe)
            <div class="card"><p class="ui-cell-sub" style="margin:0">{{ __('a11.cannot_change_own_roles') }}</p></div>
        @else
            <x-form :action="route('access.users.roles', $user)" method="PUT" :submit="__('a11.save_roles')">
                <x-form.section :title="__('ui.roles')" :description="__('a11.roles_hint')" />
                <x-form.checkbox-group name="roles[]" :options="$roleOptions" :value="array_values(array_diff($heldRoles, $lockedRoles))" cols="3" />
                @if($lockedRoles)
                    <p class="es-hint col-12">{{ __('a11.locked_roles', ['roles' => implode(', ', $lockedRoles)]) }}</p>
                @endif
            </x-form>
        @endif
    @endcan

    @can('users.reset_password')
        @if(! $isMe)
            <x-form :action="route('access.users.password', $user)" method="PUT" :submit="__('a11.reset_password')"
                    :confirm="__('a11.confirm_reset', ['name' => $user->name])">
                <x-form.section :title="__('a11.reset_password')" :description="__('a11.reset_hint')" />
                <x-form.input type="password" name="password" :label="__('ui.new_password')" required minlength="8" maxlength="100" autocomplete="new-password" :hint="__('a11.password_rules')" col="6" />
                <x-form.input type="password" name="password_confirmation" :label="__('ui.confirm_password')" required minlength="8" maxlength="100" autocomplete="new-password" col="6" />
            </x-form>
        @endif
    @endcan
@endif
@endsection
