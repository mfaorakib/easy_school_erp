@extends('layouts.admin')
@section('title', __('ui.asset_locations'))

@section('content')
<div class="page-head"><h1>{{ __('ui.asset_locations') }}</h1>
    <a href="{{ route('assets.locations.create') }}" class="btn">+ {{ __('ui.add') }}</a></div>
<div class="card">
    @if($locations->isEmpty())<div class="empty">{{ __('ui.no_locations') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.name') }}</th><th>{{ __('ui.fixed_assets') }}</th><th>{{ __('ui.status') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($locations as $l)
            <tr>
                <td><strong>{{ $l->name }}</strong></td>
                <td><span class="badge">{{ $l->assets_count }}</span></td>
                <td>{{ $l->is_active ? __('ui.active') : __('ui.inactive') }}</td>
                <td class="actions">
                    <a href="{{ route('assets.locations.edit', $l) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('assets.locations.destroy', $l) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
