@extends('layouts.admin')
@section('title', __('ui.id_format'))

@section('content')
<x-ui.page-head :title="__('ui.settings').' — '.__('ui.id_format')" />

<div class="card">
    <p>{{ __('a1.idfmt_intro') }}</p>
    <ul>
        <li><code>{{ '{YYYY}' }}</code> — {{ __('a1.idfmt_yyyy') }}</li>
        <li><code>{{ '{YY}' }}</code> — {{ __('a1.idfmt_yy') }}</li>
        <li><code>{{ '{SEQ:N}' }}</code> — {{ __('a1.idfmt_seq') }}</li>
    </ul>
</div>

<x-form :action="route('admission.admin.settings.update')" method="PUT">
    <x-form.input name="id_format" :label="__('ui.id_format')" required maxlength="60" :value="old('id_format', $pattern)" />
    <div class="es-field col-12">
        <p>{{ __('ui.preview') }}: <strong>{{ $example }}</strong></p>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            @foreach(['STU-{YYYY}-{SEQ:4}', '{YY}{SEQ:5}', 'STU{SEQ:6}', 'STU-{YY}-{SEQ:4}'] as $preset)
                <button type="button" class="btn btn-sm btn-ghost" data-preset="{{ $preset }}">{{ $preset }}</button>
            @endforeach
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-preset]').forEach(function (b) {
            b.addEventListener('click', function () { document.querySelector('[name=id_format]').value = b.dataset.preset; });
        });
    </script>
</x-form>
@endsection
