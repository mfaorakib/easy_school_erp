{{--
    <x-form.input name="email" label="Email" type="email" required col="6" hint="…" prefix="৳" />

    Value order: old() → :value → the <x-form :model> attribute → empty.
    Extra HTML attributes (min, max, step, maxlength, placeholder, autocomplete …) go on the <input>.
--}}
@aware(['model' => null])
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'col' => 12, 'id' => null, 'prefix' => null, 'suffix' => null, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $id ??= 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $key).'-'.substr(md5((string) $name.$label), 0, 4);
    $v = in_array($type, ['password', 'file'], true) ? null : old($key, $value ?? ($model ? data_get($model, $key) : null));
    if ($v instanceof \DateTimeInterface) {
        $v = $v->format($type === 'datetime-local' ? 'Y-m-d\TH:i' : ($type === 'time' ? 'H:i' : 'Y-m-d'));
    } elseif ($type === 'date' && is_string($v) && strlen($v) > 10) {
        $v = substr($v, 0, 10);
    } elseif ($type === 'time' && is_string($v) && strlen($v) > 5) {
        $v = substr($v, 0, 5);
    }
    $hasError = $errors->has($key);
@endphp
<x-form.field :name="$name" :label="$label" :required="$required" :hint="$hint" :col="$col" :id="$id" class="{{ $wrapper }}">
    @if($prefix || $suffix)
        <div class="es-input-group">
            @if($prefix)<span class="es-affix">{{ $prefix }}</span>@endif
            <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $v }}" @required($required) @if($hasError) aria-invalid="true" @endif {{ $attributes }}>
            @if($suffix)<span class="es-affix">{{ $suffix }}</span>@endif
        </div>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $v }}" @required($required) @if($hasError) aria-invalid="true" @endif {{ $attributes }}>
    @endif
</x-form.field>
