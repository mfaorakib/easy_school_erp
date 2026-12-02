@props(['text' => null, 'icon' => 'fa-folder-open'])
<div {{ $attributes->class(['ui-empty']) }}>
    <i class="fa-regular {{ $icon }}" aria-hidden="true"></i>
    <p>{{ $text ?? __('ui.no_records') }}</p>
    {{ $slot }}
</div>
