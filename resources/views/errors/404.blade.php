@extends(auth()->check() ? 'layouts.admin' : 'errors.bare')
@section('title', __('a11.err_404_title'))
@section('content')
    @include('errors._card', ['code' => 404, 'icon' => 'fa-compass', 'title' => __('a11.err_404_title'), 'text' => __('a11.err_404_text')])
@endsection
