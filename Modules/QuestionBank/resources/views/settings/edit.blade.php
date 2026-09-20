@extends('layouts.admin')
@section('title', __('ui.settings'))

@section('content')
<div class="page-head"><h1>{{ __('ui.qb_papers') }} — {{ __('ui.settings') }}</h1>
    <a href="{{ route('qb.chapters.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <p style="opacity:.75;margin-top:0">{{ __('ui.qb_settings_help') }}</p>
    <form method="POST" action="{{ route('qb.settings.update') }}">
        @csrf @method('PUT')
        <label>Gemini API Key</label>
        <input name="qb_gemini_api_key" value="{{ old('qb_gemini_api_key', $s['qb_gemini_api_key']) }}" placeholder="AIza...">
        @error('qb_gemini_api_key')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <label style="margin-top:.75rem">Gemini Model</label>
        <input name="qb_gemini_model" value="{{ old('qb_gemini_model', $s['qb_gemini_model']) }}" required placeholder="gemini-2.0-flash">
        @error('qb_gemini_model')<small class="badge btn-danger">{{ $message }}</small>@enderror

        <div style="margin-top:1.25rem"><button class="btn">{{ __('ui.update') }}</button></div>
    </form>
</div>
@endsection
