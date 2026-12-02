@php
    $__rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false);

    // Shell data comes from PortalLayoutComposer. The fallbacks only matter if
    // this layout is ever rendered outside the portal routes.
    $portalChildren = $portalChildren ?? collect();
    $portalActiveChild = $portalActiveChild ?? null;
    $portalIsStudent = $portalIsStudent ?? false;
    $portalSchoolName = $portalSchoolName ?? config('app.name');
    $portalSchoolLogo = $portalSchoolLogo ?? null;

    $portalLabel = $portalIsStudent ? __('ui.gp_student_portal') : __('ui.parent_portal');
    $childUrl = $portalActiveChild ? route('portal.children.show', $portalActiveChild->id) : route('portal.dashboard');
    $userName = auth()->user()?->name ?? '';
    $initial = \Modules\GuardianPortal\Support\PortalFormat::initials($portalSchoolName);
    $userInitials = \Modules\GuardianPortal\Support\PortalFormat::initials($userName);

    $isHome = request()->routeIs('portal.dashboard');
    $isChild = request()->routeIs('portal.children.*');
    $isFees = request()->routeIs('portal.payments.*', 'portal.pay.*');
    $isNotices = request()->routeIs('portal.notices.*');
    $isProfile = request()->routeIs('profile.*');
    $isExams = request()->routeIs('onlineexam.*');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $__rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', __('ui.parent_portal')) — {{ $portalSchoolName }}</title>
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
        <a href="{{ route('portal.dashboard') }}" class="brand">
            @if($portalSchoolLogo)
                <img src="{{ $portalSchoolLogo }}" alt="" class="brand-logo">
            @else
                <span class="brand-logo" aria-hidden="true">{{ $initial }}</span>
            @endif
            <span class="brand-text">
                <span class="brand-name">{{ $portalSchoolName }}</span>
                <span class="brand-sub">{{ $portalLabel }}</span>
            </span>
        </a>

        <nav class="side-nav">
            <a href="{{ route('portal.dashboard') }}" class="side-link" @if($isHome) aria-current="page" @endif><i class="fa-solid fa-house" aria-hidden="true"></i>{{ __('ui.gp_home') }}</a>

            @if($portalIsStudent || $portalChildren->count() <= 1)
                <a href="{{ $childUrl }}" class="side-link" @if($isChild) aria-current="page" @endif><i class="fa-solid fa-user-graduate" aria-hidden="true"></i>{{ $portalIsStudent ? __('ui.gp_my_studies') : __('ui.children') }}</a>
            @else
                <div class="side-label">{{ __('ui.my_children') }}</div>
                @foreach($portalChildren as $c)
                    <a href="{{ route('portal.children.show', $c->id) }}" class="side-link" @if($isChild && $portalActiveChild && $portalActiveChild->id === $c->id) aria-current="page" @endif>
                        <span class="avatar avatar-sm" aria-hidden="true">{{ \Modules\GuardianPortal\Support\PortalFormat::initials($c->full_name) }}</span>{{ $c->full_name }}
                    </a>
                @endforeach
                <div class="side-label">&nbsp;</div>
            @endif

            <a href="{{ route('portal.payments.index') }}" class="side-link" @if($isFees) aria-current="page" @endif><i class="fa-solid fa-wallet" aria-hidden="true"></i>{{ __('ui.payment_history') }}</a>
            <a href="{{ route('portal.notices.index') }}" class="side-link" @if($isNotices) aria-current="page" @endif><i class="fa-solid fa-bullhorn" aria-hidden="true"></i>{{ __('ui.notices') }}</a>
            @can('online_exam.take')
                <a href="{{ route('onlineexam.student.index') }}" class="side-link" @if($isExams) aria-current="page" @endif><i class="fa-solid fa-laptop-file" aria-hidden="true"></i>{{ __('ui.my_exams') }}</a>
            @endcan
            <a href="{{ route('profile.edit') }}" class="side-link" @if($isProfile) aria-current="page" @endif><i class="fa-solid fa-circle-user" aria-hidden="true"></i>{{ __('ui.my_profile') }}</a>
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
                <a href="{{ route('portal.dashboard') }}" class="brand">
                    @if($portalSchoolLogo)
                        <img src="{{ $portalSchoolLogo }}" alt="" class="brand-logo">
                    @else
                        <span class="brand-logo" aria-hidden="true">{{ $initial }}</span>
                    @endif
                    <span class="brand-text">
                        <span class="brand-name">{{ $portalSchoolName }}</span>
                        <span class="brand-sub">{{ $portalLabel }}</span>
                    </span>
                </a>
                <div class="appbar-actions">
                    {{-- Push opt-in: the toggle stays hidden until the browser can do push. --}}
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
    <a href="{{ route('portal.dashboard') }}" class="tab" @if($isHome) aria-current="page" @endif>
        <i class="fa-solid fa-house" aria-hidden="true"></i><span>{{ __('ui.gp_home') }}</span>
    </a>
    <a href="{{ $childUrl }}" class="tab" @if($isChild) aria-current="page" @endif>
        <i class="fa-solid fa-user-graduate" aria-hidden="true"></i><span>{{ $portalIsStudent ? __('ui.gp_my_studies') : __('ui.children') }}</span>
    </a>
    <a href="{{ route('portal.payments.index') }}" class="tab" @if($isFees) aria-current="page" @endif>
        <i class="fa-solid fa-wallet" aria-hidden="true"></i><span>{{ __('ui.fees') }}</span>
    </a>
    <a href="{{ route('portal.notices.index') }}" class="tab" @if($isNotices) aria-current="page" @endif>
        <i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span>{{ __('ui.notices') }}</span>
    </a>
    <button type="button" class="tab" data-open-sheet aria-haspopup="dialog" aria-expanded="false" @if($isProfile || $isExams) aria-current="page" @endif>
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
        <a href="{{ route('profile.edit') }}" class="sheet-link"><i class="fa-solid fa-circle-user" aria-hidden="true"></i>{{ __('ui.my_profile') }}</a>
        @can('online_exam.take')
            <a href="{{ route('onlineexam.student.index') }}" class="sheet-link"><i class="fa-solid fa-laptop-file" aria-hidden="true"></i>{{ __('ui.my_exams') }}</a>
        @endcan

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
