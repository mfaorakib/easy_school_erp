{{-- 419: the form's security token expired (page left open too long / session ended). Always bare: the session may be gone. --}}
@extends('errors.bare')
@section('title', __('a11.err_419_title'))
@section('content')
    @include('errors._card', ['code' => 419, 'icon' => 'fa-hourglass-end', 'title' => __('a11.err_419_title'), 'text' => __('a11.err_419_text'), 'reload' => true])
@endsection
