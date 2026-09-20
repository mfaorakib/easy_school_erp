@extends('layouts.admin')
@section('title', __('ui.asset_categories'))

@section('content')
<div class="page-head"><h1>{{ __('ui.asset_categories') }}</h1>
    <a href="{{ route('assets.categories.create') }}" class="btn">+ {{ __('ui.add') }}</a></div>
<div class="card">
    @if($categories->isEmpty())<div class="empty">{{ __('ui.no_categories') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>{{ __('ui.name') }}</th><th>{{ __('ui.fixed_assets') }}</th><th>{{ __('ui.status') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($categories as $c)
            <tr>
                <td><strong>{{ $c->name }}</strong></td>
                <td><span class="badge">{{ $c->assets_count }}</span></td>
                <td>{{ $c->is_active ? __('ui.active') : __('ui.inactive') }}</td>
                <td class="actions">
                    <a href="{{ route('assets.categories.edit', $c) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('assets.categories.destroy', $c) }}" onsubmit="return confirm('{{ __('ui.delete') }}?')">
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
