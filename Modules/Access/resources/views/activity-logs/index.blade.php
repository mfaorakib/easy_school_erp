@extends('layouts.admin')
@section('title', __('ui.activity_log'))

@section('content')
<div class="page-head">
    <h1>{{ __('ui.activity_log') }}</h1>
</div>

<div class="card">
    <form method="GET" action="{{ route('access.activity-logs.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <input name="q" value="{{ $q }}" placeholder="{{ __('ui.search') }}...">
        <input type="date" name="from" value="{{ $from }}">
        <input type="date" name="to" value="{{ $to }}">
        <button class="btn btn-sm">{{ __('ui.search') }}</button>
    </form>
</div>

<div class="card">
    @if($logs->isEmpty())
        <div class="empty">{{ __('ui.no_activity_logs') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('ui.user') }}</th>
                <th>{{ __('ui.action') }}</th>
                <th>{{ __('ui.description') }}</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
        @foreach($logs as $log)
            <tr>
                <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                <td>{{ $log->causer_name ?? '—' }}</td>
                <td><span class="badge">{{ $log->action }}</span></td>
                <td>{{ $log->description }}</td>
                <td>{{ $log->ip_address }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $logs->links() }}</div>
    @endif
</div>
@endsection
