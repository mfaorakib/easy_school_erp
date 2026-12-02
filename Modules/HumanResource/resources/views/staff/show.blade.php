@extends('layouts.admin')
@section('title', $staff->displayName().' — '.__('ui.staff'))

@section('content')
@include('humanresource::staff.profile.styles')

<div class="tp-profile">
<x-ui.page-head :title="$staff->displayName()" :subtitle="__('ui.staff').($staff->staff_no ? ' · '.__('a2.staff_no').' '.$staff->staff_no : '')" :back="route('hr.staff.index')">
    @can('hr.edit')
        <a href="{{ route('hr.staff.edit', $staff) }}" class="btn"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

@include('humanresource::staff.profile.header')
@include('humanresource::staff.profile.nav')

@include('humanresource::staff.profile.tabs.'.$tab)
</div>
@endsection
