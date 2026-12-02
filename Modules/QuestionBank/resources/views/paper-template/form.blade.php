@extends('layouts.admin')
@section('title', __('ui.paper_design'))

@section('content')
@php
    $logoUrl = $template->logo_path
        ? (\Illuminate\Support\Str::startsWith($template->logo_path, ['http://', 'https://', 'data:']) ? $template->logo_path : asset('storage/'.$template->logo_path))
        : null;
@endphp

<x-ui.page-head :title="__('ui.paper_design')" :back="route('qb.papers.index')" />

<style>
    .qb-design{ display:grid; gap:1.25rem; grid-template-columns:repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); align-items:start; }
    .qb-design > .card{ margin:0; }
    .qb-preview{ padding:0; overflow:hidden; }
    .qb-preview-head{ padding:.8rem 1rem; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; gap:.5rem; flex-wrap:wrap; }
    .qb-preview iframe{ width:100%; height:70vh; border:0; display:block; background:#e5e7eb; }
</style>

<div class="qb-design">
    <x-form :action="route('qb.paperTemplate.update')" method="PUT" :model="$template" :files="true">
        <x-form.input name="accent_color" type="color" :label="__('ui.accent_color')" :hint="__('ui.paper_accent_color_hint')"
                      :value="$template->accent_color ?: '#4f46e5'" col="6" />
        <x-form.select name="font_family" :label="__('ui.font_style')" :blank="false" :value="$template->font_family ?: 'bangla'" col="6"
                       :options="['bangla' => 'Bangla (Kalpurush)', 'sans' => __('a6.font_sans'), 'serif' => __('a6.font_serif')]" />

        <x-form.radio name="columns" :label="__('ui.qb_columns')" :value="$template->columns ?: 1" col="6"
                      :options="[1 => __('ui.qb_columns_one'), 2 => __('ui.qb_columns_two')]" />
        <x-form.file name="logo" :label="__('ui.logo')" accept="image/*" :current="$logoUrl" col="6" />

        <x-form.checkbox name="show_watermark" :label="__('ui.qb_show_watermark')" :checked="$template->show_watermark" col="6" />
        <x-form.input name="watermark_text" :label="__('ui.qb_watermark_text')" maxlength="60" placeholder="e.g. DRAFT" col="6" />

        <x-form.input name="footer_note" :label="__('ui.footer_note').' ('.__('ui.optional').')'" maxlength="255"
                      placeholder="e.g. শুভ কামনা / Best of luck" />

        <x-slot:actions>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('qb.paperTemplate.preview') }}" formtarget="paperPreviewFrame" formnovalidate>
                <i class="fa-solid fa-eye" aria-hidden="true"></i>{{ __('ui.preview') }}
            </button>
            <button type="submit" class="btn btn-ghost" formaction="{{ route('qb.paperTemplate.preview') }}" formtarget="_blank" formnovalidate>
                <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i>{{ __('a6.open_new_tab') }}
            </button>
        </x-slot:actions>
    </x-form>

    <div class="card qb-preview">
        <div class="qb-preview-head">
            <strong><i class="fa-solid fa-eye" aria-hidden="true"></i> {{ __('ui.preview') }}</strong>
            <small style="color:var(--muted)">{{ __('a6.click_preview') }}</small>
        </div>
        <iframe name="paperPreviewFrame" src="about:blank" title="{{ __('ui.preview') }}"></iframe>
    </div>
</div>
@endsection
