{{--
    A set of checkboxes posting name[] — use instead of <select multiple> for a short
    list of choices (days of week, permissions, subjects). Long lists get a filter box
    and a Select-all toggle.

        <x-form.checkbox-group name="days[]" label="Weekly off" :options="$days" :value="$selectedDays" cols="3" />
--}}
@aware(['model' => null])
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'hint' => null, 'col' => 12, 'cols' => 3, 'wrapper' => '', 'filter' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], (string) $name), '.');
    $current = old($key, $value ?? ($model ? data_get($model, $key) : []));
    $selected = collect(is_array($current) || $current instanceof \Illuminate\Support\Collection ? $current : [$current])->map(fn ($x) => (string) $x)->all();
    $opts = $options instanceof \Illuminate\Support\Collection ? $options->all() : (array) $options;
    $fieldName = str_ends_with((string) $name, '[]') ? $name : $name.'[]';
    $filter ??= count($opts) > 10;
@endphp
<x-form.field :name="$name" :hint="$hint" :col="$col" class="{{ $wrapper }}">
    <div class="es-cbgroup" data-cbgroup>
        <div class="es-cbgroup-head">
            @if($label)<span class="es-label">{{ $label }}@if($required)<span class="es-req">*</span>@endif</span>@endif
            <span class="es-cbgroup-tools">
                @if($filter)<input type="search" class="es-cbgroup-filter" data-cb-filter placeholder="{{ __('kit.search') }}" aria-label="{{ __('kit.search') }}">@endif
                <button type="button" class="btn btn-sm btn-ghost" data-cb-all>{{ __('kit.select_all') }}</button>
            </span>
        </div>
        <div class="es-cbgroup-grid" style="--cols:{{ (int) $cols }}">
            @foreach($opts as $k => $text)
                <label class="es-cbitem" data-cb-item="{{ \Illuminate\Support\Str::lower(strip_tags((string) $text)) }}">
                    <input type="checkbox" name="{{ $fieldName }}" value="{{ $k }}" @checked(in_array((string) $k, $selected, true)) {{ $attributes }}>
                    <span>{{ $text }}</span>
                </label>
            @endforeach
        </div>
    </div>
</x-form.field>
