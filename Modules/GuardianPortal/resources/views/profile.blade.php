@extends('guardianportal::layouts.portal')

@section('title', __('ui.my_profile'))

@section('content')
    <x-gp::page-header :title="__('ui.my_profile')"/>

    <div style="max-width:720px">
        @include('partials.profile-form')
    </div>
@endsection
