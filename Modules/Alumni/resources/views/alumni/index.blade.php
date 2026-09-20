@extends('layouts.admin')
@section('title', __('ui.alumni'))

@section('content')
<div class="page-head"><h1>{{ __('ui.alumni') }}</h1>
    <a href="{{ route('alumni.create') }}" class="btn">+ {{ __('ui.register_alumni') }}</a></div>

<div class="card">
    <form method="GET" action="{{ route('alumni.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <input type="text" name="search" placeholder="{{ __('ui.search') }}" value="{{ $search }}">
        <select name="passing_year" onchange="this.form.submit()">
            <option value="">{{ __('ui.passing_year') }}: {{ __('ui.all') }}</option>
            @foreach($passingYears as $year)<option value="{{ $year }}" {{ (string) $passingYear === (string) $year ? 'selected' : '' }}>{{ $year }}</option>@endforeach
        </select>
        <button class="btn btn-sm">{{ __('ui.search') }}</button>
    </form>
</div>

<div class="card">
    @if($alumni->isEmpty())
        <div class="empty">{{ __('ui.no_alumni') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.name') }}</th>
                <th>{{ __('ui.passing_year') }}</th>
                <th>{{ __('ui.last_class') }}</th>
                <th>{{ __('ui.current_occupation') }}</th>
                <th>{{ __('ui.phone') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($alumni as $a)
            <tr>
                <td><a href="{{ route('alumni.show', $a) }}">{{ $a->name }}</a></td>
                <td>{{ $a->passing_year }}</td>
                <td>{{ $a->last_class ?? '—' }}</td>
                <td>{{ $a->current_occupation ?? '—' }}</td>
                <td>{{ $a->phone ?? '—' }}</td>
                <td><span class="badge">{{ $a->is_active ? __('ui.active') : __('ui.inactive') }}</span></td>
                <td class="actions">
                    <a href="{{ route('alumni.edit', $a) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $alumni->links() }}</div>
    @endif
</div>
@endsection
