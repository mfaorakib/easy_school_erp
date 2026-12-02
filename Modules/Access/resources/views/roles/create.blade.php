@extends('layouts.admin')
@section('title', __('ui.new_role'))

@section('content')
<x-ui.page-head :title="__('ui.new_role')" :back="route('access.roles.index')" />

<x-form :action="route('access.roles.store')" :cancel="route('access.roles.index')" :submit="__('ui.create')" width="narrow">
    <x-form.input name="name" :label="__('ui.role_name')" required maxlength="60" :hint="__('a11.role_create_hint')" />
</x-form>
@endsection
