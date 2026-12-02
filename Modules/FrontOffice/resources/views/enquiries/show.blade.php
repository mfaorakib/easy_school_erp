@extends('layouts.admin')
@section('title', __('ui.enquiries'))

@section('content')
<x-ui.page-head :title="$enquiry->name" :subtitle="__('ui.enquiries')" :back="route('frontoffice.enquiries.index')">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.enquiries.edit', $enquiry) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.mobile') => $enquiry->phone,
    __('ui.email') => $enquiry->email,
    __('ui.address') => $enquiry->address,
    __('ui.classes') => $enquiry->schoolClass?->name,
    __('a8.no_of_children') => $enquiry->no_of_child,
    __('ui.source') => $enquiry->source,
    __('ui.assigned_to') => $enquiry->assignee?->displayName(),
    __('a8.enquiry_date') => $enquiry->enquiry_date?->format('d M Y'),
    __('ui.next_follow_up') => $enquiry->next_follow_up_date?->format('d M Y'),
    __('ui.status') => $enquiry->status === 'won' ? __('ui.won') : ($enquiry->status === 'lost' ? __('ui.lost') : __('ui.active_lead')),
]">
    <div class="is-wide"><dt>{{ __('ui.description') }}</dt><dd>{{ $enquiry->description ?: '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('a8.note') }}</dt><dd>{{ $enquiry->note ?: '—' }}</dd></div>
</x-ui.detail>

@can('front_office.edit')
<div class="card">
    <h2 style="margin:0 0 .25rem;font-size:1rem">{{ __('ui.add_followup') }}</h2>
    <x-form :card="false" :action="route('frontoffice.enquiries.followups.add', $enquiry)" :submit="__('ui.add_followup')">
        <x-form.input type="date" name="follow_up_date" :label="__('ui.follow_up').' '.__('ui.date')" :value="now()->toDateString()" required min="1990-01-02" max="2099-12-31" col="3" />
        <x-form.input type="date" name="next_follow_up_date" :label="__('ui.next_follow_up')" max="2099-12-31" col="3" />
        <x-form.input name="response" :label="__('a8.response')" maxlength="5000" col="3" />
        <x-form.input name="note" :label="__('a8.note')" maxlength="255" col="3" />
    </x-form>
</div>
@endcan

<x-ui.table :paginator="$followups" :title="__('ui.followups')" :empty="__('ui.no_records')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('a8.response') }}</th>
        <th>{{ __('a8.next') }}</th>
        <th>{{ __('a8.by') }}</th>
    </x-slot:head>
    @foreach($followups as $f)
        <x-ui.tr :loop="$loop" :row="$f">
            <td>{{ $f->follow_up_date?->format('d M Y') }}</td>
            <td>{{ $f->response ?: '—' }}</td>
            <td>{{ $f->next_follow_up_date?->format('d M Y') ?: '—' }}</td>
            <td>{{ $f->creator?->name ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
