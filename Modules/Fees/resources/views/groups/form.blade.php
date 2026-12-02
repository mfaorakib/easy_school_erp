@extends('layouts.admin')
@section('title', __('ui.fee_groups'))

@section('content')
<x-ui.page-head :title="($group->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.fee_groups')" :back="route('fees.groups.index')" />

<x-form :action="$group->exists ? route('fees.groups.update', $group) : route('fees.groups.store')"
        :method="$group->exists ? 'PUT' : 'POST'" :model="$group" :cancel="route('fees.groups.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="description" :label="__('ui.description')" maxlength="255" col="6" />
</x-form>
@endsection
