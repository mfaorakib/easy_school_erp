@extends('layouts.admin')
@section('title', __('ui.postal'))

@section('content')
<x-ui.page-head :title="$record->title" :subtitle="$record->type === 'receive' ? __('ui.receive') : __('ui.dispatch')" :back="route('frontoffice.postal.index', ['type' => $record->type])">
    @can('front_office.edit')
        <a href="{{ route('frontoffice.postal.edit', $record) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.type') => $record->type === 'receive' ? __('ui.receive') : __('ui.dispatch'),
    __('a8.title') => $record->title,
    __('a8.to_from') => $record->party,
    __('a8.reference_no') => $record->reference_no,
    __('ui.address') => $record->address,
    __('ui.date') => $record->postal_date?->format('d M Y'),
]">
    <div class="is-wide"><dt>{{ __('a8.note') }}</dt><dd>{{ $record->note ?: '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('a8.attachment') }}</dt><dd>
        @if($record->attachment_path)
            <a href="{{ $record->attachmentUrl() }}" target="_blank" rel="noopener" class="btn btn-sm btn-ghost"><i class="fa-solid fa-paperclip" aria-hidden="true"></i>{{ __('kit.current_file') }}</a>
        @else — @endif
    </dd></div>
</x-ui.detail>
@endsection
