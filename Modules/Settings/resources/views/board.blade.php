@extends('layouts.admin')
@section('title', __('ui.board_settings'))

@section('content')
<x-ui.page-head :title="__('ui.board_settings')" :subtitle="__('ui.board_settings_hint')" />

<x-form :action="route('settings.board.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')">
    <x-form.input name="eiin" :label="__('ui.eiin')" inputmode="numeric" maxlength="10" placeholder="123456" col="4" />
    <x-form.select name="board" :label="__('ui.board')" :options="$boards" placeholder="—" col="8" />
    <x-form.input name="school_code" :label="__('ui.school_code')" maxlength="20" col="4" />
    <x-form.input name="centre_name" :label="__('ui.centre_name')" maxlength="150" col="4" />
    <x-form.input name="centre_code" :label="__('ui.centre_code')" maxlength="20" col="4" />
    <x-form.input name="registration_prefix" :label="__('ui.registration_prefix')" maxlength="20" col="4" />
</x-form>
@endsection
