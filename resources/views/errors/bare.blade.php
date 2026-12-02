{{--
    Stand-alone layout for the error pages a visitor can meet WITHOUT a signed-in session (a 404 or an
    expired form on the login page) and for the 500 page — which must not touch the database, the
    session or Vite at all: the thing that failed may be exactly one of those. Same look as the app
    (colours, card, icon) with a Back and a Home link; everything is inline.
--}}
@php($__rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $__rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="turbo-visit-control" content="reload">
    <meta name="theme-color" content="#0d7d5e">
    <title>@yield('title') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <style>
        :root{ color-scheme:light dark; --bg:#fbf8f1; --surface:#fffdf9; --border:#eee3cf; --text:#20291f; --muted:#7d8b7a; --primary:#0d7d5e; --primary-2:#0a6a4f; --primary-soft:rgba(13,125,94,.10); }
        @media (prefers-color-scheme: dark){ :root{ --bg:#0b1512; --surface:#0f2b26; --border:#1f4a41; --text:#e6efe9; --muted:#9fc2b8; --primary-soft:rgba(13,125,94,.22); } }
        *{ box-sizing:border-box; }
        body{ margin:0; min-height:100vh; display:grid; place-items:center; padding:1rem; background:var(--bg); color:var(--text);
              font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali","Noto Naskh Arabic",sans-serif; }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>
