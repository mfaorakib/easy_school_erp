@extends('layouts.admin')
@section('title', $title)

@section('content')
<x-ui.page-head :title="$title" :subtitle="$student->full_name.' · '.__('a1.adm_no').' '.$student->admission_no" :back="$back" />

<x-form :action="$action" :method="$method ?? ($record->exists ? 'PUT' : 'POST')" :model="$record" :cancel="$back" :files="$files ?? false">
    @if(is_string(request('return')) && request('return') !== '')
        <input type="hidden" name="return" value="{{ request('return') }}">
    @endif
    @include($fields)
</x-form>
@endsection
