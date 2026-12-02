@php
    $__rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);

    // Shell data comes from StaffPortalLayoutComposer. The fallbacks only matter if
    // this layout is ever rendered outside the portal routes.
    $portalSchoolName = $portalSchoolName ?? config('app.name');
    $portalSchoolLogo = $portalSchoolLogo ?? null;

    $userName = auth()->user()?->name ?? '';
    $initial = mb_strtoupper(mb_substr($portalSchoolName, 0, 1));
    $userInitials = mb_strtoupper(mb_substr($userName, 0, 1));

    $isHome = request()->routeIs('staffportal.dashboard');
    $isPay = request()->routeIs('staffportal.payslips.*');
    $isAtt = request()->routeIs('staffportal.attendance.*');
    $isAdv = request()->routeIs('staffportal.advances.*');
    $isRes = request()->routeIs('staffportal.resignation.*');
    $isProfile = request()->routeIs('profile.*');
    $canWorkspace = auth()->user()?->can('dashboard.view');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $__rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', __('ui.staff_portal')) — {{ $portalSchoolName }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#0d7d5e">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ $portalSchoolName }}">
    <script>
        // Apply the saved theme before first paint so a dark-mode user never sees a white flash.
        try { var t = localStorage.getItem('es-theme'); if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t); } catch (e) {}
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }
    </script>
    {{-- Same design system as the parent / student portal: green theme, bottom tab bar on phones, sidebar on desktop. --}}
    @include('guardianportal::layouts.partials.styles')
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    @vite(['resources/css/app.css'])
    @yield('head')
</head>
<body>
<a href="#main" class="skip-link">{{ __('ui.gp_skip') }}</a>

<div class="shell">
    {{-- ============ Sidebar (desktop / large tablets) ============ --}}
    <aside class="sidebar" aria-label="{{ __('ui.gp_main_menu') }}">
        <a href="{{ route('staffportal.dashboard') }}" class="brand">
            @if($portalSchoolLogo)
                <img src="{{ $portalSchoolLogo }}" alt="" class="brand-logo">
            @else
                <span class="brand-logo" aria-hidden="true">{{ $initial }}</span>
            @endif
            <span class="brand-text">
                <span class="brand-name">{{ $portalSchoolName }}</span>
                <span class="brand-sub">{{ __('ui.staff_portal') }}</span>
            </span>
        </a>

        <nav class="side-nav">
            <a href="{{ route('staffportal.dashboard') }}" class="side-link" @if($isHome) aria-current="page" @endif><i class="fa-solid fa-house" aria-hidden="true"></i>{{ __('ui.gp_home') }}</a>
            <a href="{{ route('staffportal.payslips.index') }}" class="side-link" @if($isPay) aria-current="page" @endif><i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i>{{ __('ui.my_payslips') }}</a>
            <a href="{{ route('staffportal.attendance.index') }}" class="side-link" @if($isAtt) aria-current="page" @endif><i class="fa-solid fa-calendar-check" aria-hidden="true"></i>{{ __('ui.my_attendance') }}</a>
            <a href="{{ route('staffportal.advances.index') }}" class="side-link" @if($isAdv) aria-current="page" @endif><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('ui.salary_advance') }}</a>
            <a href="{{ route('staffportal.resignation.index') }}" class="side-link" @if($isRes) aria-current="page" @endif><i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>{{ __('ui.resignation') }}</a>
            @can('leave.view')
                <a href="{{ route('leave.applications.index') }}" class="side-link"><i class="fa-solid fa-umbrella-beach" aria-hidden="true"></i>{{ __('ui.leave_applications') }}</a>
            @endcan
            <a href="{{ route('profile.edit') }}" class="side-link" @if($isProfile) aria-current="page" @endif><i class="fa-solid fa-circle-user" aria-hidden="true"></i>{{ __('ui.my_profile') }}</a>
            @if($canWorkspace)
                <a href="{{ route('dashboard') }}" class="side-link"><i class="fa-solid fa-table-columns" aria-hidden="true"></i>{{ __('a2.main_workspace') }}</a>
            @endif
        </nav>

        <div class="side-foot">
            <div>
                <div class="sheet-label" style="margin-top:0">{{ __('ui.language') }}</div>
                <div class="seg">
                    @foreach(config('locales.available') as $code => $meta)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" aria-current="{{ app()->getLocale() === $code ? 'true' : 'false' }}">{{ $meta['native'] }}</a>
                    @endforeach
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button type="submit" class="btn btn-ghost btn-block"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ __('ui.log_out') }}</button>
            </form>
        </div>
    </aside>

    <div class="main-col">
        {{-- ============ App bar ============ --}}
        <header class="appbar">
            <div class="appbar-in">
                <a href="{{ route('staffportal.dashboard') }}" class="brand">
                    @if($portalSchoolLogo)
                        <img src="{{ $portalSchoolLogo }}" alt="" class="brand-logo">
                    @else
                        <span class="brand-logo" aria-hidden="true">{{ $initial }}</span>
                    @endif
                    <span class="brand-text">
                        <span class="brand-name">{{ $portalSchoolName }}</span>
                        <span class="brand-sub">{{ __('ui.staff_portal') }}</span>
                    </span>
                </a>
                <div class="appbar-actions">
                    <button type="button" class="icon-btn" id="pushToggle" hidden aria-label="{{ __('ui.enable_push') }}" title="{{ __('ui.enable_push') }}"><i class="fa-solid fa-bell-slash" aria-hidden="true"></i></button>
                    <button type="button" class="icon-btn" id="themeToggle" aria-label="{{ __('ui.toggle_theme') }}" title="{{ __('ui.toggle_theme') }}"><i class="fa-solid fa-moon" aria-hidden="true"></i></button>
                    <a href="{{ route('profile.edit') }}" class="who" title="{{ __('ui.my_profile') }}">
                        <span class="avatar avatar-sm" aria-hidden="true">{{ $userInitials }}</span>{{ $userName }}
                    </a>
                </div>
            </div>
        </header>

        <main id="main" class="content" tabindex="-1">
            <div class="page">
                @include('partials.toast-stack')
                @yield('content')
            </div>
        </main>
    </div>
</div>

{{-- ============ Bottom tab bar (phones / small tablets) ============ --}}
<nav class="tabbar" aria-label="{{ __('ui.gp_main_menu') }}">
    <a href="{{ route('staffportal.dashboard') }}" class="tab" @if($isHome) aria-current="page" @endif>
        <i class="fa-solid fa-house" aria-hidden="true"></i><span>{{ __('ui.gp_home') }}</span>
    </a>
    <a href="{{ route('staffportal.payslips.index') }}" class="tab" @if($isPay) aria-current="page" @endif>
        <i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i><span>{{ __('ui.payslips') }}</span>
    </a>
    <a href="{{ route('staffportal.attendance.index') }}" class="tab" @if($isAtt) aria-current="page" @endif>
        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i><span>{{ __('ui.attendance') }}</span>
    </a>
    <a href="{{ route('staffportal.advances.index') }}" class="tab" @if($isAdv) aria-current="page" @endif>
        <i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i><span>{{ __('a2.advance_short') }}</span>
    </a>
    <button type="button" class="tab" data-open-sheet aria-haspopup="dialog" aria-expanded="false" @if($isRes || $isProfile) aria-current="page" @endif>
        <i class="fa-solid fa-ellipsis" aria-hidden="true"></i><span>{{ __('ui.gp_more') }}</span>
    </button>
</nav>

{{-- ============ "More" sheet ============ --}}
<dialog id="moreSheet" class="sheet" aria-labelledby="moreTitle">
    <div class="sheet-grab" aria-hidden="true"></div>
    <div class="sheet-head">
        <span class="avatar" aria-hidden="true">{{ $userInitials }}</span>
        <div style="min-width:0">
            <small>{{ __('ui.gp_signed_in_as') }}</small>
            <div class="who-name" id="moreTitle">{{ $userName }}</div>
        </div>
        <button type="button" class="icon-btn sheet-close" data-close-sheet aria-label="{{ __('ui.close') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="sheet-body">
        <a href="{{ route('staffportal.resignation.index') }}" class="sheet-link"><i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>{{ __('ui.resignation') }}</a>
        @can('leave.view')
            <a href="{{ route('leave.applications.index') }}" class="sheet-link"><i class="fa-solid fa-umbrella-beach" aria-hidden="true"></i>{{ __('ui.leave_applications') }}</a>
        @endcan
        <a href="{{ route('profile.edit') }}" class="sheet-link"><i class="fa-solid fa-circle-user" aria-hidden="true"></i>{{ __('ui.my_profile') }}</a>
        @if($canWorkspace)
            <a href="{{ route('dashboard') }}" class="sheet-link"><i class="fa-solid fa-table-columns" aria-hidden="true"></i>{{ __('a2.main_workspace') }}</a>
        @endif

        <div class="sheet-label">{{ __('ui.language') }}</div>
        <div class="seg">
            @foreach(config('locales.available') as $code => $meta)
                <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" aria-current="{{ app()->getLocale() === $code ? 'true' : 'false' }}">{{ $meta['native'] }}</a>
            @endforeach
        </div>

        <form method="POST" action="{{ route('logout') }}" style="margin-top:1rem">@csrf
            <button type="submit" class="btn btn-danger btn-block"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ __('ui.log_out') }}</button>
        </form>
    </div>
</dialog>

@include('guardianportal::layouts.partials.scripts')
@stack('scripts')
</body>
</html>
