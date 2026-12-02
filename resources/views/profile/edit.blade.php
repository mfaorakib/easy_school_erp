@extends('layouts.admin')
@section('title', __('ui.my_profile'))

@section('content')
<x-ui.page-head :title="__('ui.my_profile')" />

@include('partials.profile-form')
@endsection
