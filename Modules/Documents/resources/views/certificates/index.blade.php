@extends('layouts.admin')
@section('title', __('ui.certificates'))

@section('content')
<x-ui.page-head :title="__('ui.certificates')" />

@if($template && $template->holder_type === 'general')
    {{-- A general certificate has no recipient: pick the template, then print it. --}}
    <div class="card">
        <form method="GET" action="{{ route('documents.certificates.index') }}" class="es-form" data-auto-submit>
            <x-form.select name="template_id" :label="__('ui.template')" :options="$templates" :value="request('template_id')" :placeholder="__('a9.pick_template')" />
        </form>
        <form method="POST" action="{{ route('documents.certificates.generate') }}" target="_blank" class="es-form-actions">
            @csrf
            <input type="hidden" name="template_id" value="{{ $template->id }}">
            <button class="btn" type="submit"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.generate_print') }}</button>
            <button class="btn btn-ghost" type="submit" formaction="{{ route('documents.certificates.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</button>
        </form>
    </div>
@else
    @include('documents::partials.picker', ['kind' => 'certificates'])
@endif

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
                    <a href="{{ route('documents.certificates.replay', $log) }}" target="_blank" rel="noopener" class="ui-act is-extra" title="{{ __('ui.view_again') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view_again') }}</span></a>
                    {{-- The same past generation as a PDF file (a certificate keeps the serial it was issued with). --}}
                    <a href="{{ route('documents.certificates.replay', [$log, 'format' => 'pdf']) }}" download class="ui-act is-extra" title="{{ __('ui.download_pdf') }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>{{ __('ui.download_pdf') }}</span></a>
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
