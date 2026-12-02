{{-- 403: signed in -> inside the app shell (sidebar shows only what this user may open); guest -> bare. --}}
@extends(auth()->check() ? 'layouts.admin' : 'errors.bare')
@section('title', __('a11.err_403_title'))
@section('content')
    @include('errors._card', ['code' => 403, 'icon' => 'fa-lock', 'title' => __('a11.err_403_title'), 'text' => __('a11.err_403_text')])
@endsection
