{{--
    Label + control + hint + validation error, one design for every form.

        <x-gp::field name="from_date" type="date" :label="__('ui.from_date')" required/>
        <x-gp::field name="leave_type_id" type="select" :label="..." required> <option>…</option> </x-gp::field>
        <x-gp::field name="reason" type="textarea" :label="..." maxlength="1000"/>

    Re-fills from old() after a failed submit. Extra attributes (maxlength,
    min, autocomplete, inputmode, …) go straight onto the control.
--}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'id' => null, 'rows' => 4])
@php
    $id = $id ?? 'f-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
    $error = $errors->first($name);
    $current = old($name, $value);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}@if($required)<span aria-hidden="true" style="color:var(--danger)"> *</span>@endif</label>
    @if($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes }}>{{ $slot }}</select>
    @elseif($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes }}>{{ $current }}</textarea>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes }}>
    @endif
    @if($hint)<div class="field-hint" id="{{ $id }}-hint">{{ $hint }}</div>@endif
    @if($error)<div class="field-error" id="{{ $id }}-error" role="alert">{{ $error }}</div>@endif
</div>
