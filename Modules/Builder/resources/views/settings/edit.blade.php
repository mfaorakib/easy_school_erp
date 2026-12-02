@extends('layouts.admin')
@section('title', __('ui.site_settings'))

@section('content')
<x-ui.page-head :title="__('ui.site_settings')">
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('ui.view_site') }}</a>
</x-ui.page-head>

<x-form :action="route('builder.settings.update')" method="PUT" :model="$settings" :files="true" :submit="__('ui.save')">
    <x-form.section :title="__('ui.branding')" />
    <x-form.input name="site_name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.input name="tagline" :label="__('a10.tagline')" maxlength="255" col="6" />

    <x-form.file name="logo" :label="__('ui.logo')" accept="image/png,image/jpeg,image/gif,image/webp" :hint="__('a10.image_hint')"
                 :current="$settings->logo_path ? \Modules\Builder\Services\BuilderService::media($settings->logo_path) : null" col="6" />
    <x-form.file name="favicon" :label="__('a10.favicon')" accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/gif,image/webp" :hint="__('a10.favicon_hint')"
                 :current="$settings->favicon_path ? \Modules\Builder\Services\BuilderService::media($settings->favicon_path) : null" col="6" />
    @if($settings->logo_path)
        <x-form.checkbox name="remove_logo" :label="__('a10.remove_logo')" :checked="false" col="6" />
    @endif
    @if($settings->favicon_path)
        <x-form.checkbox name="remove_favicon" :label="__('a10.remove_favicon')" :checked="false" col="6" />
    @endif
    <x-form.textarea name="footer_text" :label="__('a10.footer_text')" rows="3" maxlength="255" :hint="__('a10.footer_text_hint')" />

    <x-form.section :title="__('a10.colours')" />
    <x-form.input name="primary_color" type="color" :label="__('ui.primary_color')" required col="3" />
    <x-form.input name="secondary_color" type="color" :label="__('ui.secondary_color')" required col="3" />

    <x-form.section :title="__('a10.contact')" />
    <x-form.input name="phone" type="tel" :label="__('ui.phone')" maxlength="60" col="6" />
    <x-form.input name="email" type="email" :label="__('ui.email')" maxlength="255" col="6" />
    <x-form.input name="address" :label="__('ui.address')" maxlength="255" />

    <x-form.section :title="__('ui.social_links')" />
    <x-form.input name="facebook" type="url" label="Facebook" placeholder="https://…" maxlength="255" col="6" />
    <x-form.input name="twitter" type="url" label="Twitter" placeholder="https://…" maxlength="255" col="6" />
    <x-form.input name="youtube" type="url" label="YouTube" placeholder="https://…" maxlength="255" col="6" />
    <x-form.input name="linkedin" type="url" label="LinkedIn" placeholder="https://…" maxlength="255" col="6" />
</x-form>
@endsection
