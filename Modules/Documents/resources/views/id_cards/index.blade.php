@extends('layouts.admin')
@section('title', __('ui.id_cards'))

@section('content')
<x-ui.page-head :title="__('ui.id_cards')" />

@include('documents::partials.picker', ['kind' => 'idCards'])

<x-ui.table :paginator="$history" :title="__('ui.history')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.template') }}</th>
        <th class="col-num">{{ __('ui.recipients') }}</th>
        <th>{{ __('ui.generated_by') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($history as $log)
        <x-ui.tr :loop="$loop" :row="$log">
            <td><div class="ui-cell-title">{{ $log->template?->name ?? '—' }}</div></td>
            <td class="col-num"><x-ui.badge tone="info" :label="$log->holder_count" /></td>
            <td>{{ $log->generatedBy?->name ?? '—' }}</td>
            <td>{{ $log->generated_at?->format('d M Y, h:i A') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions>
                    <a href="{{ route('documents.idCards.replay', $log) }}" target="_blank" rel="noopener" class="ui-act is-extra" title="{{ __('ui.view_again') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view_again') }}</span></a>
                    {{-- The same past generation as a PDF file. --}}
                    <a href="{{ route('documents.idCards.replay', [$log, 'format' => 'pdf']) }}" download class="ui-act is-extra" title="{{ __('ui.download_pdf') }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>{{ __('ui.download_pdf') }}</span></a>
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
