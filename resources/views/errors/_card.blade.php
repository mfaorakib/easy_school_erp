{{--
    The error card shared by 403 / 404 / 419 / 500.
    Expects: $code, $icon, $title, $text. `$reload` adds a "Reload" button (419, 500).

    "Back" goes back in the history when there is one and falls back to the home link otherwise;
    "Dashboard" is /app, which sends every kind of user (staff, guardian, student, guest) to the right home.
--}}
@php($__home = \Illuminate\Support\Facades\Route::has('app.home') ? route('app.home') : url('/'))
@include('errors._style')
<div class="err" role="alert">
    <div class="ic"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i></div>
    <div class="code">{{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $text }}</p>
    <div class="row">
        <a href="{{ $__home }}" onclick="if (history.length > 1) { history.back(); return false; }"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>{{ __('a11.err_back') }}</a>
        @if(! empty($reload))
            <a href="{{ url()->current() }}" onclick="location.reload(); return false;"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i>{{ __('a11.err_reload') }}</a>
        @endif
        <a href="{{ $__home }}" class="primary" data-turbo="false"><i class="fa-solid fa-house" aria-hidden="true"></i>{{ __('ui.dashboard') }}</a>
    </div>
</div>
