@extends('layouts.admin')
@section('title', $title)

@section('content')
<x-ui.page-head :title="($item->exists ? __('ui.edit') : __('ui.add')).' — '.$title" :back="route($routeBase.'.index')" />

<x-form :action="$item->exists ? route($routeBase.'.update', $item->id) : route($routeBase.'.store')"
        :method="$item->exists ? 'PUT' : 'POST'" :model="$item" :cancel="route($routeBase.'.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="100" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$item->exists ? $item->is_active : true" col="4" />
</x-form>
@endsection
