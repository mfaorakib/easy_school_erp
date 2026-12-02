{{--
    Page heading with optional back arrow, subtitle and action buttons.

        <x-ui.page-head :title="__('ui.fee_groups')" :subtitle="..." :back="route('fees.index')">
            <x-ui.btn-add :href="route('fees.groups.create')" can="fees.masters.create" />
        </x-ui.page-head>

    The default slot is the right-hand action area.
--}}
@props(['title', 'subtitle' => null, 'back' => null])
<div class="ui-head page-head">
    <div class="ui-head-main">
        @if($back)
            <a href="{{ $back }}" class="ui-back" aria-label="{{ __('ui.back') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></a>
        @endif
        <div>
            <h1>{{ $title }}</h1>
            @if($subtitle)<p class="ui-head-sub">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if(trim((string) $slot) !== '')
        <div class="ui-head-actions">{{ $slot }}</div>
    @endif
</div>
