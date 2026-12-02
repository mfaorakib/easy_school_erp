@extends('layouts.admin')
@section('title', __('ui.sms_settings'))

@section('content')
<x-ui.page-head :title="__('ui.sms_settings')" />

<x-form :action="route('settings.sms.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')" autocomplete="off">
    <x-form.input name="sms_provider" :label="__('a10.provider')" maxlength="60" placeholder="Twilio / none" col="6" />
    <x-form.input name="sms_sender_id" :label="__('a10.sender_id')" maxlength="60" col="6" />
    <x-form.input name="sms_api_key" type="password" :label="__('a10.api_key')" maxlength="255" autocomplete="new-password" col="6"
                  :hint="$hasKey ? __('a10.secret_saved') : null" />
    @if($hasKey)
        <x-form.checkbox name="clear_sms_api_key" :label="__('a10.clear_api_key')" :checked="false" />
    @endif
</x-form>
@endsection
