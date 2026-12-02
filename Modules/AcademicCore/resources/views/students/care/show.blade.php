@extends('layouts.admin')
@section('title', $title)

@section('content')
<x-ui.page-head :title="$title" :subtitle="$student->full_name.' · '.__('a1.adm_no').' '.$student->admission_no" :back="$back">
    @if($canEdit)
        <a href="{{ route('academic.students.care.'.$key.'.edit', [$student, $record, 'return' => request()->query('return')]) }}" class="btn"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endif
</x-ui.page-head>

<x-ui.detail :items="$details" />
@endsection
