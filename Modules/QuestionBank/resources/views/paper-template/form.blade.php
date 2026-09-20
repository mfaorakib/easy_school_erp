@extends('layouts.admin')
@section('title', __('ui.paper_design'))

@section('content')
<div class="page-head"><h1>{{ __('ui.paper_design') }}</h1>
    <a href="{{ route('qb.papers.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div style="display:flex;gap:1.25rem;align-items:flex-start;flex-wrap:wrap">
<div class="card" style="flex:1 1 420px">
    <form method="POST" enctype="multipart/form-data" action="{{ route('qb.paperTemplate.update') }}">
        @csrf @method('PUT')
        <div class="grid">
            <div><label>{{ __('ui.accent_color') }}</label>
                <input name="accent_color" type="color" value="{{ old('accent_color', $template->accent_color ?: '#4f46e5') }}" style="height:2.4rem;padding:.2rem">
                <small>{{ __('ui.paper_accent_color_hint') }}</small>
                @error('accent_color')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.font_style') }}</label>
                <select name="font_family">
                    <option value="bangla" {{ old('font_family', $template->font_family ?: 'bangla') === 'bangla' ? 'selected' : '' }}>Bangla (Kalpurush)</option>
                    <option value="sans" {{ old('font_family', $template->font_family) === 'sans' ? 'selected' : '' }}>Modern sans-serif</option>
                    <option value="serif" {{ old('font_family', $template->font_family) === 'serif' ? 'selected' : '' }}>Classic serif</option>
                </select>
                @error('font_family')<small class="text-danger">{{ $message }}</small>@enderror
            </div>

            <div><label>{{ __('ui.qb_columns') }}</label>
                <select name="columns">
                    <option value="1" {{ (int) old('columns', $template->columns ?: 1) === 1 ? 'selected' : '' }}>{{ __('ui.qb_columns_one') }}</option>
                    <option value="2" {{ (int) old('columns', $template->columns) === 2 ? 'selected' : '' }}>{{ __('ui.qb_columns_two') }}</option>
                </select>
                @error('columns')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.logo') }}</label>
                <input name="logo" type="file" accept="image/*">
                @if($template->logo_path)
                    <div style="margin-top:.5rem"><img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="Logo" style="max-width:160px;max-height:80px"></div>
                @endif
                @error('logo')<small class="text-danger">{{ $message }}</small>@enderror
            </div>

            <div>
                <label><input name="show_watermark" type="checkbox" value="1" {{ old('show_watermark', $template->show_watermark) ? 'checked' : '' }}> {{ __('ui.qb_show_watermark') }}</label>
            </div>
            <div><label>{{ __('ui.qb_watermark_text') }}</label>
                <input name="watermark_text" type="text" maxlength="60" placeholder="e.g. DRAFT" value="{{ old('watermark_text', $template->watermark_text) }}">
                @error('watermark_text')<small class="text-danger">{{ $message }}</small>@enderror
            </div>

            <div style="grid-column:1/-1"><label>{{ __('ui.footer_note') }} ({{ __('ui.optional') }})</label>
                <input name="footer_note" type="text" maxlength="255" placeholder="e.g. শুভ কামনা / Best of luck" value="{{ old('footer_note', $template->footer_note) }}">
                @error('footer_note')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
        </div>
        <div style="margin-top:1.25rem;display:flex;gap:.6rem;flex-wrap:wrap">
            <button class="btn">{{ __('ui.save') }}</button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('qb.paperTemplate.preview') }}" formtarget="paperPreviewFrame" formnovalidate>
                <i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}
            </button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('qb.paperTemplate.preview') }}" formtarget="_blank" formnovalidate>
                <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> Open in New Tab
            </button>
        </div>
    </form>
</div>

<div class="card" style="flex:1 1 360px;min-width:320px;position:sticky;top:1rem;padding:0;overflow:hidden">
    <div style="padding:.8rem 1rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
        <strong><i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}</strong>
        <small style="color:var(--muted)">Click "Preview" to refresh</small>
    </div>
    <iframe name="paperPreviewFrame" src="about:blank" title="Paper preview" style="width:100%;height:70vh;border:0;display:block;background:#e5e7eb"></iframe>
</div>
</div>
@endsection
