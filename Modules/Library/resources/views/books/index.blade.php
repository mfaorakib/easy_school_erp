@extends('layouts.admin')
@section('title', __('ui.books'))

@section('content')
<div class="page-head"><h1>{{ __('ui.books') }}</h1>
    <div class="actions">
        @include('partials.export-menu', ['route' => 'library.books.export', 'params' => ['q' => request('q')]])
        <a href="{{ route('library.books.create') }}" class="btn">+ {{ __('ui.add') }}</a>
    </div>
</div>
<form method="GET" class="card" style="margin-bottom:1rem;display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap">
    <div style="flex:1;min-width:200px">
        <label style="margin-top:0">{{ __('ui.search') }}</label>
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Title, author, or ISBN">
    </div>
    <button type="submit" class="btn btn-sm">{{ __('ui.search') }}</button>
    @if(request('q'))<a href="{{ route('library.books.index') }}" class="btn btn-sm btn-ghost">{{ __('ui.clear') }}</a>@endif
</form>
<div class="card">
    @if($books->isEmpty())<div class="empty">{{ __('ui.no_records') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr><th>Title</th><th>Author</th><th>Category</th><th>Rack</th><th>Qty</th><th>{{ __('ui.available') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($books as $b)
            <tr>
                <td><strong>{{ $b->title }}</strong></td>
                <td>{{ $b->author ?? '—' }}</td>
                <td>{{ optional($b->category)->name ?? '—' }}</td>
                <td>{{ $b->rack ?? '—' }}</td>
                <td>{{ $b->quantity }}</td>
                <td><span class="badge">{{ $b->available }}</span></td>
                <td class="actions">
                    <a href="{{ route('library.books.edit', $b) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('library.books.destroy', $b) }}" onsubmit="return confirm('Delete?')">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $books->links() }}</div>
    @endif
</div>
@endsection
