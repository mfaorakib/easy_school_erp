@extends('layouts.admin')
@section('title', __('ui.receipt_design'))

@section('content')
<x-ui.page-head :title="__('ui.receipt_design')" :back="route('fees.masters.index')" />

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr));gap:1.25rem;align-items:start">
    <x-form :action="route('fees.receiptTemplate.update')" method="PUT" :model="$template" :files="true" :submit="__('ui.save')">
        <x-form.input name="accent_color" type="color" :label="__('ui.accent_color')" :hint="__('ui.receipt_accent_color_hint')"
                      :value="$template->accent()" col="6" />
        <x-form.select name="font_family" :label="__('ui.font_style')" :blank="false" :value="$template->font_family ?: 'sans'" col="6"
                       :options="['sans' => __('a4.font_sans'), 'serif' => __('a4.font_serif'), 'elegant' => __('a4.font_elegant')]" />
        <x-form.file name="logo" :label="__('ui.logo')" accept="image/*" :current="$template->logo_path ? (\Illuminate\Support\Str::startsWith($template->logo_path, ['http://','https://','data:']) ? $template->logo_path : asset('storage/'.$template->logo_path)) : null" />
        <x-form.input name="signature_label" :label="__('ui.signature_label')" maxlength="100" placeholder="Authorized Signature" col="6" />
        <x-form.checkbox name="show_signature_line" :label="__('ui.show_signature_line')" :checked="$template->show_signature_line" col="6" />
        <x-form.input name="footer_note" :label="__('ui.footer_note').' ('.__('ui.optional').')'" maxlength="255"
                      placeholder="e.g. Thank you / কম্পিউটার জেনারেটেড রশিদ, স্বাক্ষরের প্রয়োজন নেই" />

        <x-slot:actions>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('fees.receiptTemplate.preview') }}" formtarget="receiptPreviewFrame" formnovalidate>
                <i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}
            </button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('fees.receiptTemplate.preview') }}" formtarget="_blank" formnovalidate>
                <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> {{ __('a4.open_new_tab') }}
            </button>
        </x-slot:actions>
    </x-form>

    <div class="card" style="padding:0;overflow:hidden">
        <div style="padding:.8rem 1rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
            <strong><i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}</strong>
            <small style="color:var(--muted)">{{ __('a4.preview_hint') }}</small>
        </div>
        <iframe name="receiptPreviewFrame" src="about:blank" title="{{ __('ui.preview') }}" style="width:100%;height:70vh;border:0;display:block;background:#e5e7eb"></iframe>
    </div>
</div>
@endsection
