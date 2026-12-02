@extends('layouts.admin')
@section('title', __('ui.visitors'))

@section('content')
<x-ui.page-head :title="$visitor->name" :subtitle="__('ui.visitors')" :back="route('frontoffice.visitors.index')">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.visitors.edit', $visitor) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @if(! $visitor->isCheckedOut())
            <form method="POST" action="{{ route('frontoffice.visitors.checkout', $visitor) }}" style="display:inline">@csrf<button class="btn btn-ghost"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ __('ui.check_out') }}</button></form>
        @endif
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $visitor->name,
    __('ui.mobile') => $visitor->phone,
    __('ui.purpose') => $visitor->purpose,
    __('ui.to_meet') => $visitor->to_meet,
    __('a8.id_card') => $visitor->id_card,
    __('a8.no_of_persons') => $visitor->no_of_person,
    __('ui.visit_date') => $visitor->visit_date?->format('d M Y'),
    __('a8.in_time') => $visitor->in_time ? substr($visitor->in_time, 0, 5) : null,
    __('a8.out_time') => $visitor->out_time ? substr($visitor->out_time, 0, 5) : null,
    __('ui.status') => $visitor->isCheckedOut() ? __('ui.checked_out') : __('ui.in_premises'),
    __('a8.note') => $visitor->note,
]" />
@endsection
