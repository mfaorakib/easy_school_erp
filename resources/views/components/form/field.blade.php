{{--
    Internal wrapper for every form control: label, required star, hint, error.
    Used by x-form.input / select / textarea / file / ... — pages rarely use it directly.
--}}
@props(['name', 'label' => null, 'required' => false, 'hint' => null, 'col' => 12, 'id' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $err = $errors->first($key);
@endphp
<div {{ $attributes->class(['es-field', 'col-'.$col, 'has-error' => (bool) $err]) }}>
    @if($label)
        <label @if($id) for="{{ $id }}" @endif>{{ $label }}@if($required)<span class="es-req" aria-hidden="true">*</span>@endif</label>
    @endif
    {{ $slot }}
    @if($hint)<p class="es-hint">{{ $hint }}</p>@endif
    @if($err)<p class="es-error" role="alert">{{ $err }}</p>@endif
</div>
