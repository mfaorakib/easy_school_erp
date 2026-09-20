@extends('layouts.admin')
@section('title', __('ui.items'))

@section('content')
<div class="page-head"><h1>{{ __('ui.items') }}</h1>
    <a href="{{ route('inventory.items.create') }}" class="btn">+ {{ __('ui.add') }}</a></div>
<form method="GET" class="card" style="margin-bottom:1rem;display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap">
    <div style="flex:1;min-width:200px">
        <label style="margin-top:0">{{ __('ui.search') }}</label>
        <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('ui.name') }}">
    </div>
    <button type="submit" class="btn btn-sm">{{ __('ui.search') }}</button>
    @if(request('q'))<a href="{{ route('inventory.items.index') }}" class="btn btn-sm btn-ghost">{{ __('ui.clear') }}</a>@endif
</form>
<div class="card">
    @if($items->isEmpty())<div class="empty">{{ __('ui.no_records') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>Name</th><th>Category</th><th>Unit</th><th>Stock</th><th></th></tr></thead>
        <tbody>
        @foreach($items as $item)
            <tr>
                <td><strong>{{ $item->name }}</strong></td>
                <td>{{ optional($item->category)->name ?? '—' }}</td>
                <td>{{ $item->unit ?? '—' }}</td>
                <td><span class="badge">{{ $item->stock }}</span></td>
                <td class="actions">
                    <a href="{{ route('inventory.items.edit', $item) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('inventory.items.destroy', $item) }}" onsubmit="return confirm('Delete?')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $items->links() }}</div>
    @endif
</div>
@endsection
