@aware(['model' => null])
@props(['name', 'label' => null, 'value' => null, 'required' => false, 'hint' => null, 'col' => 12, 'id' => null, 'rows' => 3, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $id ??= 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $key).'-'.substr(md5((string) $name.$label), 0, 4);
    $v = old($key, $value ?? ($model ? data_get($model, $key) : null));
@endphp
<x-form.field :name="$name" :label="$label" :required="$required" :hint="$hint" :col="$col" :id="$id" class="{{ $wrapper }}">
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) {{ $attributes }}>{{ $v }}</textarea>
</x-form.field>
