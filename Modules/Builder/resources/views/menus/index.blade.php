@extends('layouts.admin')
@section('title', __('ui.menus'))

@section('content')
<div class="page-head">
    <h1>{{ __('ui.menus') }}</h1>
    <div class="actions">
        <a class="btn btn-sm btn-ghost" href="{{ url('/') }}" target="_blank" rel="noopener">{{ __('ui.view_site') }}</a>
    </div>
</div>

@php
    /** Page <option>s: drafts are listed but can't be newly linked; $current keeps an existing link selectable. */
    $pageOptions = function ($current = null) use ($pages) {
        $html = '';
        foreach ($pages as $p) {
            $disabled = ! $p->is_published && (int) $current !== (int) $p->id;
            $html .= '<option value="'.$p->id.'"'.((int) $current === (int) $p->id ? ' selected' : '').($disabled ? ' disabled' : '').'>'
                .e($p->title).(! $p->is_published ? ' (draft)' : '').'</option>';
        }

        return new \Illuminate\Support\HtmlString($html);
    };
@endphp

@foreach([$header, $footer] as $menu)
@php
    $roots = $menu->items->whereNull('parent_id')->values();
    $kids = $menu->items->whereNotNull('parent_id')->groupBy('parent_id');
    $ordered = collect();
    foreach ($roots as $r) { $ordered->push($r); foreach ($kids->get($r->id, collect()) as $k) { $ordered->push($k); } }
@endphp
<div class="card">
    <div class="page-head">
        <h1>
            {{ $menu->title }}
            <span class="badge">{{ $menu->location === 'header' ? __('ui.header') : __('ui.footer') }}</span>
        </h1>
    </div>

    @if($ordered->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.label') }}</th>
                <th>{{ __('ui.link') }}</th>
                <th>New tab</th>
                <th>{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($ordered as $item)
            @php $problem = $item->problem(); @endphp
            <tr>
                <td style="overflow-wrap:anywhere">{{ $item->parent_id ? '↳ ' : '' }}{{ $item->label }}</td>
                <td style="overflow-wrap:anywhere">
                    {{ $item->pageAny && ! $item->pageAny->trashed() ? '↗ '.$item->pageAny->title : ($item->url ?: '—') }}
                    @if($problem)<br><span class="badge" style="color:#b45309">⚠ {{ $problem }} — not shown on the site</span>@endif
                </td>
                <td>{{ $item->open_new_tab ? 'Yes' : '—' }}</td>
                <td class="actions">
                    <form method="POST" action="{{ route('builder.menus.items.move', $item) }}" style="display:inline">
                        @csrf
                        <input type="hidden" name="direction" value="up">
                        <button class="btn btn-sm btn-ghost" type="submit" title="{{ __('ui.move_up') }}">{{ __('ui.move_up') }}</button>
                    </form>
                    <form method="POST" action="{{ route('builder.menus.items.move', $item) }}" style="display:inline">
                        @csrf
                        <input type="hidden" name="direction" value="down">
                        <button class="btn btn-sm btn-ghost" type="submit" title="{{ __('ui.move_down') }}">{{ __('ui.move_down') }}</button>
                    </form>
                    <form method="POST" action="{{ route('builder.menus.items.remove', $item) }}" style="display:inline"
                          onsubmit="return confirm('{{ __('ui.delete') }}?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-danger" type="submit">{{ __('ui.delete') }}</button>
                    </form>
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <form method="POST" action="{{ route('builder.menus.items.update', $item) }}">
                        @csrf
                        @method('PUT')
                        <div class="grid">
                            <div>
                                <label>{{ __('ui.label') }}</label>
                                <input type="text" name="label" maxlength="120" value="{{ $item->label }}" required>
                            </div>
                            <div>
                                <label>{{ __('ui.pages') }}</label>
                                <select name="page_id">
                                    <option value="">— {{ __('ui.link') }} URL —</option>
                                    {{ $pageOptions($item->page_id) }}
                                </select>
                            </div>
                            <div>
                                <label>{{ __('ui.link') }}</label>
                                <input type="text" name="url" maxlength="255" value="{{ $item->url }}" placeholder="/p/slug, https://… or #anchor">
                            </div>
                            <div>
                                <label>Parent</label>
                                <select name="parent_id" @disabled($kids->has($item->id))>
                                    <option value="">— top level —</option>
                                    @foreach($roots as $r)
                                        @continue($r->id === $item->id)
                                        <option value="{{ $r->id }}" @selected((int) $item->parent_id === $r->id)>{{ $r->label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label>New tab</label>
                                <input type="checkbox" name="open_new_tab" value="1" {{ $item->open_new_tab ? 'checked' : '' }}>
                            </div>
                            <div style="align-self:end">
                                <button class="btn btn-sm" type="submit">{{ __('ui.save') }}</button>
                            </div>
                        </div>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif

    <form method="POST" action="{{ route('builder.menus.items.add', $menu) }}">
        @csrf
        <div class="grid">
            <div>
                <label>{{ __('ui.label') }} *</label>
                <input type="text" name="label" maxlength="120" value="{{ old('label') }}" required>
                @error('label')<span class="badge">{{ $message }}</span>@enderror
            </div>
            <div>
                <label>{{ __('ui.pages') }}</label>
                <select name="page_id">
                    <option value="">— {{ __('ui.link') }} URL —</option>
                    {{ $pageOptions(old('page_id')) }}
                </select>
                @error('page_id')<span class="badge">{{ $message }}</span>@enderror
            </div>
            <div>
                <label>{{ __('ui.link') }}</label>
                <input type="text" name="url" maxlength="255" value="{{ old('url') }}" placeholder="/p/slug, https://… or #anchor">
                @error('url')<span class="badge">{{ $message }}</span>@enderror
            </div>
            <div>
                <label>Parent</label>
                <select name="parent_id">
                    <option value="">— top level —</option>
                    @foreach($roots as $r)
                        <option value="{{ $r->id }}">{{ $r->label }}</option>
                    @endforeach
                </select>
                @error('parent_id')<span class="badge">{{ $message }}</span>@enderror
            </div>
            <div>
                <label>New tab</label>
                <input type="checkbox" name="open_new_tab" value="1">
            </div>
            <div style="align-self:end">
                <button class="btn btn-sm" type="submit">{{ __('ui.add_item') }}</button>
            </div>
        </div>
        <p class="empty">Pick a page OR enter a URL (a web address, mailto:, tel:, a /path or a #anchor). Choose a parent to make a dropdown item.</p>
    </form>
</div>
@endforeach
@endsection
