@extends('layouts.admin')
@section('title', __('ui.stipend_programs'))

@section('content')
<div class="page-head"><h1>{{ __('ui.stipend_programs') }}</h1>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <a href="{{ route('fees.stipends.awards.index') }}" class="btn btn-ghost">{{ __('ui.stipend_awards') }}</a>
        <a href="{{ route('fees.stipends.report') }}" class="btn btn-ghost">{{ __('ui.stipend_report') }}</a>
        <a href="{{ route('fees.stipends.programs.create') }}" class="btn">+ {{ __('ui.add') }}</a>
    </div>
</div>

@if($errors->any())
    <div class="card" style="border-color:#dc2626;color:#b91c1c;margin-bottom:1rem">{{ $errors->first() }}</div>
@endif

<div class="card">
    @if($programs->isEmpty())<div class="empty">{{ __('ui.no_records') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr>
            <th>{{ __('ui.name') }}</th><th>{{ __('ui.stipend_source') }}</th><th>{{ __('ui.stipend_funder') }}</th>
            <th>{{ __('ui.stipend_default_amount') }}</th><th>{{ __('ui.stipend_awards') }}</th><th>{{ __('ui.status') }}</th><th></th>
        </tr></thead>
        <tbody>
        @foreach($programs as $p)
            <tr>
                <td><strong>{{ $p->name }}</strong>@if($p->code)<br><small>{{ $p->code }}</small>@endif</td>
                <td><span class="badge">{{ __('ui.stipend_source_'.$p->source) }}</span></td>
                <td>{{ $p->funder ?? '—' }}</td>
                <td>{{ number_format((float) $p->default_amount, 2) }}</td>
                <td>{{ $p->awards_count }}</td>
                <td>@if($p->is_active)<span class="badge badge-success">{{ __('ui.active') }}</span>@else<span class="badge">{{ __('ui.inactive') }}</span>@endif</td>
                <td class="actions">
                    <a href="{{ route('fees.stipends.programs.edit', $p) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                    <form method="POST" action="{{ route('fees.stipends.programs.destroy', $p) }}" onsubmit="return confirm('Delete?')">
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
