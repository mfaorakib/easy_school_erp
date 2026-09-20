@extends('layouts.admin')
@section('title', __('ui.receipt_design'))

@section('content')
<div class="page-head"><h1>{{ __('ui.receipt_design') }}</h1>
    <a href="{{ route('fees.masters.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div style="display:flex;gap:1.25rem;align-items:flex-start;flex-wrap:wrap">
<div class="card" style="flex:1 1 420px">
    <form method="POST" enctype="multipart/form-data" action="{{ route('fees.receiptTemplate.update') }}">
        @csrf @method('PUT')
        <div class="grid">
            <div><label>{{ __('ui.accent_color') }}</label>
                <input name="accent_color" type="color" value="{{ old('accent_color', $template->accent_color ?: '#0f766e') }}" style="height:2.4rem;padding:.2rem">
                <small>{{ __('ui.receipt_accent_color_hint') }}</small>
                @error('accent_color')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.font_style') }}</label>
                <select name="font_family">
                    <option value="sans" {{ old('font_family', $template->font_family ?: 'sans') === 'sans' ? 'selected' : '' }}>Modern sans-serif</option>
                    <option value="serif" {{ old('font_family', $template->font_family) === 'serif' ? 'selected' : '' }}>Classic serif</option>
                    <option value="elegant" {{ old('font_family', $template->font_family) === 'elegant' ? 'selected' : '' }}>Elegant serif</option>
                </select>
                @error('font_family')<small class="text-danger">{{ $message }}</small>@enderror
            </div>

            <div><label>{{ __('ui.logo') }}</label>
                <input name="logo" type="file" accept="image/*">
                @if($template->logo_path)
                    <div style="margin-top:.5rem"><img src="{{ \Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path) }}" alt="Logo" style="max-width:160px;max-height:80px"></div>
                @endif
                @error('logo')<small class="text-danger">{{ $message }}</small>@enderror
            </div>

            <div><label>{{ __('ui.signature_label') }}</label>
                <input name="signature_label" type="text" maxlength="100" placeholder="Authorized Signature" value="{{ old('signature_label', $template->signature_label) }}">
                @error('signature_label')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
            <div>
                <label><input name="show_signature_line" type="checkbox" value="1" {{ old('show_signature_line', $template->show_signature_line) ? 'checked' : '' }}> {{ __('ui.show_signature_line') }}</label>
            </div>

            <div style="grid-column:1/-1"><label>{{ __('ui.footer_note') }} ({{ __('ui.optional') }})</label>
                <input name="footer_note" type="text" maxlength="255" placeholder="e.g. Thank you / কম্পিউটার জেনারেটেড রশিদ, স্বাক্ষরের প্রয়োজন নেই" value="{{ old('footer_note', $template->footer_note) }}">
                @error('footer_note')<small class="text-danger">{{ $message }}</small>@enderror
            </div>
        </div>
        <div style="margin-top:1.25rem;display:flex;gap:.6rem;flex-wrap:wrap">
            <button class="btn">{{ __('ui.save') }}</button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('fees.receiptTemplate.preview') }}" formtarget="receiptPreviewFrame" formnovalidate>
                <i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}
            </button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('fees.receiptTemplate.preview') }}" formtarget="_blank" formnovalidate>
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
    <iframe name="receiptPreviewFrame" src="about:blank" title="Receipt preview" style="width:100%;height:70vh;border:0;display:block;background:#e5e7eb"></iframe>
</div>
</div>
@endsection
