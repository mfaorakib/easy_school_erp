@extends('layouts.admin')
@section('title', 'Add Academic Year')

@section('content')
<div class="page-head"><h1>Add Academic Year</h1>
    <a href="{{ route('foundation.academic-years.index') }}" class="btn btn-ghost">Back</a></div>

<div class="card max-w-full" style="max-width:480px">
    <form method="POST" action="{{ route('foundation.academic-years.store') }}">
        @csrf

        <label>Title *</label>
        <input name="title" value="{{ old('title', $suggestedYear) }}" required>

        <label>Year *</label>
        <input name="year" type="number" value="{{ old('year', $suggestedYear) }}" required>

        <label>Start date *</label>
        <input name="start_date" type="date" value="{{ old('start_date', $suggestedYear.'-01-01') }}" required>

        <label>End date *</label>
        <input name="end_date" type="date" value="{{ old('end_date', $suggestedYear.'-12-31') }}" required>

        <p class="l" style="color:var(--muted);font-size:.82rem">The new year is created inactive — nothing changes for anyone until you explicitly activate it from the list.</p>

        <div style="margin-top:1.25rem"><button class="btn">Create</button></div>
    </form>
</div>
@endsection
