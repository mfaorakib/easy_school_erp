@extends('layouts.app')

@section('title', __('a11.sign_in'))

@section('content')
<div class="auth-card">
    <h1>{{ \App\Support\School::name() }}</h1>
    <p class="muted">{{ __('a11.sign_in_to_continue') }}</p>

    @if (session('status'))
        <div class="alert" style="background:#14532d;color:#bbf7d0">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif

    {{-- data-turbo="false": always a real page load, so no stylesheet from this page can leak into the dashboard (QA L-1). --}}
    <form method="POST" action="{{ route('login') }}" data-turbo="false">
        @csrf
        <label for="identifier">{{ __('a11.identifier') }}</label>
        <input id="identifier" name="identifier" value="{{ old('identifier') }}" autofocus required autocomplete="username" autocapitalize="none" spellcheck="false">

        <label for="password">{{ __('a11.password') }}</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">

        <label class="check">
            <input type="checkbox" name="remember" value="1"> {{ __('a11.remember_me') }}
        </label>

        <button type="submit">{{ __('a11.sign_in') }}</button>
    </form>

    <p style="margin-top:1.25rem;text-align:center"><a href="{{ route('password.request') }}" class="logout" data-turbo="false">{{ __('ui.forgot_password') }}</a></p>
</div>
@endsection
