@extends('layouts.admin')
@section('title', __('ui.settings'))

@section('content')
<x-ui.page-head :title="__('ui.qb_papers').' — '.__('ui.settings')" :back="route('qb.chapters.index')" />

<x-form :action="route('qb.settings.update')" method="PUT" :cancel="route('qb.chapters.index')" autocomplete="off">
    <div class="es-field col-12"><p style="margin:0;opacity:.75">{{ __('ui.qb_settings_help') }}</p></div>

    {{-- Never pre-filled: the saved key is not sent to the browser at all. --}}
    <x-form.input name="qb_gemini_api_key" type="password" label="Gemini API Key" value="" maxlength="255" autocomplete="new-password"
                  :placeholder="$s['has_gemini_api_key'] ? '•••• '.__('a6.key_saved') : 'AIza...'" />
    @if($s['has_gemini_api_key'])
        <x-form.checkbox name="remove_gemini_api_key" :label="__('a6.remove_key')" :checked="false" :unchecked="null" />
    @endif

    <x-form.input name="qb_gemini_model" label="Gemini Model" required maxlength="100" placeholder="gemini-2.0-flash" :value="$s['qb_gemini_model']" />
</x-form>
@endsection
