{{--
    The green "this is whose page it is" banner: photo, name, class/section and
    the fee position. The default slot holds action buttons.
--}}
@props(['student', 'due' => 0, 'showDue' => true, 'tag' => 'h2'])
@php
    $record = $student->liveRecord()->with(['schoolClass', 'section'])->first();
    $bits = array_filter([
        $record?->schoolClass?->name ? __('ui.class').': '.$record->schoolClass->name : null,
        $record?->section?->name ? __('ui.section').': '.$record->section->name : null,
        $record?->roll_no ? __('ui.roll').': '.$record->roll_no : null,
    ]);
@endphp
<section {{ $attributes->class(['hero']) }}>
    <div class="hero-top">
        <x-gp::avatar :name="$student->full_name" :photo="$student->photo" size="lg" :ring="true"/>
        <div style="min-width:0">
            <{{ $tag }} class="hero-name">{{ $student->full_name }}</{{ $tag }}>
            <div class="hero-meta">{{ $bits ? implode(' · ', $bits) : '—' }}</div>
        </div>
    </div>
    @if($showDue || ! $slot->isEmpty())
        <div class="hero-bottom">
            @if($showDue)
                <div class="hero-due">
                    <small>{{ __('ui.gp_fees_due') }}</small>
                    <strong class="num">{{ $due > 0 ? \Modules\GuardianPortal\Support\PortalFormat::money($due) : '✓ '.__('ui.gp_all_paid') }}</strong>
                </div>
            @endif
            @if(! $slot->isEmpty())<div class="hero-actions">{{ $slot }}</div>@endif
        </div>
    @endif
</section>
