{{--
    Searchable dropdown (every <select> in the app is searchable; this is the form-aware wrapper).

        <x-form.select name="class_id" label="Class" :options="$classes" required col="6" placeholder="Select class" />
        <x-form.select name="roles[]" label="Roles" :options="$roles" multiple />

    options: [value => label] (Collection ok) or [Group => [value => label]] for optgroups.
    Put your own <option>s in the slot to override :options.
--}}
@aware(['model' => null])
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'hint' => null, 'col' => 12, 'id' => null, 'multiple' => false, 'placeholder' => null, 'blank' => true, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $id ??= 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $key).'-'.substr(md5((string) $name.$label), 0, 4);
    $current = old($key, $value ?? ($model ? data_get($model, $key) : null));
    $selected = collect(is_array($current) || $current instanceof \Illuminate\Support\Collection ? $current : [$current])
        ->filter(fn ($x) => $x !== null && $x !== '')->map(fn ($x) => is_bool($x) ? (string) (int) $x : (string) $x)->values()->all();
    $opts = $options instanceof \Illuminate\Support\Collection ? $options->all() : (array) $options;
    $isSel = fn ($k) => in_array(is_bool($k) ? (string) (int) $k : (string) $k, $selected, true);
    $fieldName = $multiple && ! str_ends_with((string) $name, '[]') ? $name.'[]' : $name;
@endphp
<x-form.field :name="$name" :label="$label" :required="$required" :hint="$hint" :col="$col" :id="$id" class="{{ $wrapper }}">
    <select id="{{ $id }}" name="{{ $fieldName }}" @required($required) @if($multiple) multiple @endif {{ $attributes }}>
        @if(trim((string) $slot) !== '')
            {{ $slot }}
        @else
            @if(! $multiple && $blank)<option value="">{{ $placeholder ?? __('kit.choose') }}</option>@endif
            @foreach($opts as $k => $text)
                @if(is_array($text) || $text instanceof \Illuminate\Support\Collection)
                    <optgroup label="{{ $k }}">
                        @foreach($text as $k2 => $l2)<option value="{{ $k2 }}" @selected($isSel($k2))>{{ $l2 }}</option>@endforeach
                    </optgroup>
                @else
                    <option value="{{ $k }}" @selected($isSel($k))>{{ $text }}</option>
                @endif
            @endforeach
        @endif
    </select>
</x-form.field>
