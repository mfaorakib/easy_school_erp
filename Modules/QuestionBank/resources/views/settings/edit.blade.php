@extends('layouts.admin')
@section('title', __('ui.settings'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_papers') }} — {{ __('ui.settings') }}</h1>
    <a href="{{ route('qb.chapters.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <p style="opacity:.75;margin-top:0">{{ __('ui.qb_settings_help') }}</p>
    <form method="POST" action="{{ route('qb.settings.update') }}" autocomplete="off">
        @csrf @method('PUT')
        <label>Gemini API Key</label>
        {{-- Never pre-filled: the saved key is not sent to the browser at all. --}}
        <input type="password" name="qb_gemini_api_key" value="" maxlength="255" autocomplete="new-password"
               placeholder="{{ $s['has_gemini_api_key'] ? '•••• saved — leave blank to keep it' : 'AIza...' }}">
        @error('qb_gemini_api_key')<small class="badge btn-danger">{{ $message }}</small>@enderror
        @if($s['has_gemini_api_key'])
            <label style="display:flex;gap:.4rem;align-items:center;margin-top:.4rem;font-weight:400">
                <input type="checkbox" name="remove_gemini_api_key" value="1"> Remove the saved key
            </label>
        @endif

        <label style="margin-top:.75rem">Gemini Model</label>
        <input name="qb_gemini_model" value="{{ old('qb_gemini_model', $s['qb_gemini_model']) }}" required maxlength="100" placeholder="gemini-2.0-flash">
        @error('qb_gemini_model')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.update') }}</button></div>
    </form>
</div>
@endsection
