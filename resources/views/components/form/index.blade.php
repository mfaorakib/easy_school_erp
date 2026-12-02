{{--
    <x-form> — the single form shell for the whole system.

        <x-form :action="route('fees.groups.store')" :cancel="route('fees.groups.index')" :model="$group">
            <x-form.input name="name" label="Name" required col="6" />
            <x-form.select name="type" label="Type" :options="$types" col="6" />
            <x-form.textarea name="description" label="Description" />
        </x-form>

    Props
      action    form URL
      method    POST (default) | PUT | PATCH | DELETE | GET — spoofed automatically
      model     record being edited; inputs read their value from it (old() wins)
      files     true for uploads (sets multipart/form-data)
      cancel    URL of the Cancel button (omit for none)
      submit    label of the submit button (default: Save, or Update for an existing model)
      card      true (default) wraps the form in a card; false when already inside one
      width     narrow | wide | full (card width) — default full
      confirm   message → asks before submitting
      grid      false to lay the slot out yourself instead of the 12-column grid
    Slots: default (the fields), actions (extra buttons next to Save).
--}}
@props(['action' => '', 'method' => 'POST', 'model' => null, 'files' => false, 'cancel' => null, 'submit' => null, 'card' => true, 'width' => 'full', 'confirm' => null, 'grid' => true])
@php
    $verb = strtoupper($method);
    $real = $verb === 'GET' ? 'GET' : 'POST';
    $label = $submit ?? (($model && ($model->exists ?? false)) ? __('ui.update') : __('ui.save'));
@endphp
@if($card)<div class="card form-{{ $width }}">@endif
<form method="{{ $real }}" action="{{ $action }}" {{ $attributes->class(['es-form']) }} @if($files) enctype="multipart/form-data" @endif @if($confirm) data-confirm="{{ $confirm }}" data-confirm-tone="neutral" @endif>
    @if($real === 'POST')
        @csrf
        @if($verb !== 'POST') @method($verb) @endif
    @endif

    @if($errors->any())
        <div class="es-form-errors" role="alert">
            <strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ __('kit.fix_errors') }}</strong>
            @if($errors->count() > 1)
                <ul>@foreach(array_slice($errors->all(), 0, 6) as $m)<li>{{ $m }}</li>@endforeach</ul>
            @endif
        </div>
    @endif

    @if($grid)<div class="es-form-grid">{{ $slot }}</div>@else {{ $slot }} @endif

    <div class="es-form-actions">
        <button type="submit" class="btn"><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $label }}</button>
        @isset($actions){{ $actions }}@endisset
        @if($cancel)<a href="{{ $cancel }}" class="btn btn-ghost">{{ __('ui.cancel') }}</a>@endif
    </div>
</form>
@if($card)</div>@endif
