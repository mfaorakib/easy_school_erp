@extends('layouts.admin')
@section('title', __('ui.email_settings'))

@section('content')
<x-ui.page-head :title="__('ui.email_settings')" />

<x-form :action="route('settings.email.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')" autocomplete="off">
    <x-form.section :title="__('a10.smtp_server')" :description="__('a10.smtp_hint')" />
    <x-form.input name="mail_host" :label="__('a10.smtp_host')" maxlength="255" placeholder="smtp.example.com" col="8" />
    <x-form.input name="mail_port" type="number" :label="__('a10.port')" min="1" max="65535" step="1" placeholder="587" col="4" />
    <x-form.input name="mail_username" :label="__('a10.username')" maxlength="255" autocomplete="off" col="6" />
    <x-form.input name="mail_password" type="password" :label="__('a10.password')" maxlength="255" autocomplete="new-password" col="6"
                  :hint="$hasPassword ? __('a10.secret_saved') : null" />
    @if($hasPassword)
        <x-form.checkbox name="clear_mail_password" :label="__('a10.clear_password')" :checked="false" />
    @endif
    <x-form.select name="mail_encryption" :label="__('a10.encryption')" :options="['tls' => 'TLS', 'ssl' => 'SSL', 'none' => __('a10.none')]" :blank="false" col="4" />

    <x-form.section :title="__('a10.sender')" />
    <x-form.input name="mail_from_address" type="email" :label="__('a10.from_address')" maxlength="255" col="6" />
    <x-form.input name="mail_from_name" :label="__('a10.from_name')" maxlength="255" col="6" />
</x-form>
@endsection
