{{-- 500: always bare — it must not touch the database, session or Vite, which may be what failed. --}}
@extends('errors.bare')
@section('title', __('a11.err_500_title'))
@section('content')
    @include('errors._card', ['code' => 500, 'icon' => 'fa-triangle-exclamation', 'title' => __('a11.err_500_title'), 'text' => __('a11.err_500_text'), 'reload' => true])
@endsection
