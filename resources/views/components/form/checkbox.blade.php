{{--
    One yes/no checkbox. Posts 1 when ticked and 0 when not (a hidden input carries the 0),
    so "untick to turn off" works on update.

        <x-form.checkbox name="is_active" label="Active" hint="Inactive items are hidden" :checked="$m->is_active" />
--}}
@aware(['model' => null])
@props(['name', 'label', 'value' => 1, 'checked' => null, 'hint' => null, 'col' => 12, 'id' => null, 'unchecked' => 0, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $id ??= 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $key).'-'.substr(md5((string) $name.$label), 0, 4);
    $state = old($key, $checked ?? ($model ? data_get($model, $key) : null));
    $on = is_bool($state) ? $state : (! is_null($state) && ((string) $state === (string) $value || in_array($state, [1, '1', true, 'on'], true)));
@endphp
<x-form.field :name="$name" :col="$col" class="{{ $wrapper }}">
    <label class="es-check" for="{{ $id }}">
        @if($unchecked !== null)<input type="hidden" name="{{ $name }}" value="{{ $unchecked }}">@endif
        <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($on) {{ $attributes }}>
        <span>{{ $label }}@if($hint)<small>{{ $hint }}</small>@endif</span>
    </label>
</x-form.field>
