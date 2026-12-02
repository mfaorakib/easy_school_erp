{{-- Pick exactly one of a few choices: <x-form.radio name="gender" label="Gender" :options="['male'=>'Male','female'=>'Female']" /> --}}
@aware(['model' => null])
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'hint' => null, 'col' => 12, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $current = (string) old($key, $value ?? ($model ? data_get($model, $key) : ''));
    $opts = $options instanceof \Illuminate\Support\Collection ? $options->all() : (array) $options;
@endphp
<x-form.field :name="$name" :hint="$hint" :col="$col" class="{{ $wrapper }}">
    @if($label)<span class="es-label">{{ $label }}@if($required)<span class="es-req">*</span>@endif</span>@endif
    <div class="es-radio-row">
        @foreach($opts as $k => $text)
            <label><input type="radio" name="{{ $name }}" value="{{ $k }}" @checked($current === (string) $k) @required($required) {{ $attributes }}> {{ $text }}</label>
        @endforeach
    </div>
</x-form.field>
