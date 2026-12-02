@extends('layouts.admin')
@section('title', __('bc.send_title'))

@section('content')
<x-ui.page-head :title="__('bc.send_title')" :subtitle="__('bc.send_sub')" :back="route('communication.broadcasts.index')">
    <a href="{{ route('communication.templates.index') }}" class="btn btn-ghost"><i class="fa-solid fa-clone" aria-hidden="true"></i>{{ __('bc.templates_title') }}</a>
</x-ui.page-head>

<div class="card" style="margin-bottom:1rem">
    <p class="es-hint" style="margin:0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('bc.push_note') }}</p>
</div>

@if($templates->isNotEmpty())
    <div class="card" style="margin-bottom:1rem">
        <div class="es-form-grid">
            <x-form.select name="use_template" :label="__('bc.start_from_template')" :options="$templates" :placeholder="__('bc.no_template')" col="6"
                           onchange="if(this.value){location.href='{{ route('communication.broadcasts.create') }}?template='+this.value+'&audience='+encodeURIComponent(document.querySelector('select[name=audience]').value)}" />
        </div>
    </div>
@endif

<style>.bc-opt[hidden]{ display:none !important; }</style>

{{-- data-turbo="false": the preview answers a POST with the page itself (200), not a redirect, and Turbo Drive drops
     such a response. A plain browser submit renders it; the Send button redirects to the log either way. --}}
<x-form :action="route('communication.broadcasts.preview')" :submit="__('bc.preview')" :cancel="route('communication.broadcasts.index')" data-turbo="false">
    <x-form.select name="audience" :label="__('bc.audience')" :options="$audiences" :value="$audience" required col="6" :blank="false" />

    <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" :value="request('class_id')" col="3" wrapper="bc-opt bc-opt-class" :placeholder="__('bc.choose_class')" />
    <x-form.select name="section_id" :label="__('ui.section')" :options="$sections" :value="request('section_id')" col="3" wrapper="bc-opt bc-opt-class" :placeholder="__('bc.all_sections')" />
    <x-form.input name="min_due" type="number" step="0.01" min="0.01" max="9999999" :label="__('bc.min_due')" :value="request('min_due', 1)" prefix="৳" col="3" wrapper="bc-opt bc-opt-fee_due" />
    <x-form.input name="date" type="date" :label="__('bc.absent_on')" :value="request('date', now()->toDateString())" col="3" wrapper="bc-opt bc-opt-absent" />

    <x-form.input name="title" :label="__('bc.msg_title')" :value="$title" required maxlength="120" />
    <x-form.textarea name="body" :label="__('bc.msg_body')" :value="$body" required rows="4" maxlength="500" :hint="__('bc.placeholder_hint')" />

    @if($preview)
        <x-slot:actions>
            @if($preview['recipients'] > 0)
                <button type="submit" class="btn" formaction="{{ route('communication.broadcasts.store') }}"
                        data-confirm="{{ __('bc.confirm_send', ['n' => $preview['recipients']]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('bc.send_now') }}">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>{{ __('bc.send_to', ['n' => $preview['recipients']]) }}
                </button>
            @endif
        </x-slot:actions>
    @endif
</x-form>

@if($preview)
    <div class="stat-grid" style="margin-top:1rem">
        <div class="stat"><div class="n">{{ $preview['targets'] }}</div><div class="l">{{ $audience === 'staff' ? __('bc.stat_staff') : __('bc.stat_students') }}</div></div>
        <div class="stat"><div class="n">{{ $preview['recipients'] }}</div><div class="l">{{ __('bc.stat_recipients') }}</div></div>
        <div class="stat"><div class="n">{{ $preview['push'] }}</div><div class="l">{{ __('bc.stat_push') }}</div></div>
        <div class="stat"><div class="n">{{ $preview['no_account'] }}</div><div class="l">{{ __('bc.stat_no_account') }}</div></div>
    </div>

    <div class="card" style="margin-top:1rem">
        @if($preview['recipients'] === 0)
            <p class="es-hint" style="margin:0"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('bc.nobody') }}</p>
        @else
            <p class="es-hint">{{ __('bc.sample_for', ['name' => $preview['sample']['name']]) }}</p>
            <div class="ui-cell-title">{{ $preview['sample']['title'] }}</div>
            <div style="white-space:pre-line">{{ $preview['sample']['body'] }}</div>

            @if($preview['push'] < $preview['recipients'])
                <p class="es-hint" style="margin-top:.8rem"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    {{ __('bc.reach_gap', ['n' => $preview['recipients'] - $preview['push']]) }}</p>
            @endif
            @if($preview['no_account'] > 0)
                <p class="es-hint"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('bc.no_account_gap', ['n' => $preview['no_account']]) }}</p>
            @endif
        @endif
    </div>
@endif

<script>
    (function () {
        var sel = document.querySelector('select[name="audience"]');
        if (!sel) return;
        function sync() {
            document.querySelectorAll('.bc-opt').forEach(function (el) { el.hidden = !el.classList.contains('bc-opt-' + sel.value); });
        }
        sel.addEventListener('change', sync);
        sync();
    })();
</script>
@endsection
