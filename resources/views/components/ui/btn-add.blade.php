{{-- "+ Add" button. `can` hides it when the signed-in user lacks that permission. --}}
@props(['href', 'label' => null, 'can' => null, 'icon' => 'fa-plus'])
@if(! $can || auth()->user()?->can($can))
    <a href="{{ $href }}" {{ $attributes->class(['btn']) }}>
        <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>{{ $label ?? __('ui.add') }}
    </a>
@endif
