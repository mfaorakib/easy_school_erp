{{--
    <x-form.file name="photo" label="Photo" accept="image/*" :current="$student->photoUrl()" hint="JPG/PNG, max 2 MB" />
    `current` shows the already-saved file (image preview, or a link for other types).
--}}
@props(['name', 'label' => null, 'accept' => null, 'required' => false, 'hint' => null, 'col' => 12, 'id' => null, 'current' => null, 'multiple' => false, 'wrapper' => ''])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $id ??= 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $key).'-'.substr(md5((string) $name.$label), 0, 4);
    $isImg = $current && preg_match('/\.(png|jpe?g|gif|webp|svg)(\?.*)?$/i', (string) $current);
@endphp
<x-form.field :name="$name" :label="$label" :required="$required" :hint="$hint" :col="$col" :id="$id" class="{{ $wrapper }}">
    <div class="es-file">
        @if($current)
            @if($isImg)<img class="es-file-preview" src="{{ $current }}" alt="">@else<a href="{{ $current }}" target="_blank" rel="noopener" class="btn btn-sm btn-ghost"><i class="fa-solid fa-paperclip" aria-hidden="true"></i>{{ __('kit.current_file') }}</a>@endif
        @endif
        <input id="{{ $id }}" type="file" name="{{ $multiple && ! str_ends_with((string) $name, '[]') ? $name.'[]' : $name }}" @if($accept) accept="{{ $accept }}" @endif @if($multiple) multiple @endif @required($required) {{ $attributes }}>
    </div>
</x-form.field>
