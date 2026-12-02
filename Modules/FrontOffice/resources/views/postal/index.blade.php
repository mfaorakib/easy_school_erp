@extends('layouts.admin')
@section('title', __('ui.postal'))

@section('content')
<x-ui.page-head :title="$type === 'receive' ? __('ui.receive') : ($type === 'dispatch' ? __('ui.dispatch') : __('ui.postal'))">
    <x-ui.btn-add :href="route('frontoffice.postal.create', ['type' => $type ?: 'dispatch'])" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$records" search trash selectable
            :bulk="route('frontoffice.postal.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="type" :value="$type" :placeholder="__('ui.all')"
                       :options="['dispatch' => __('ui.dispatch'), 'receive' => __('ui.receive')]" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('a8.title') }}</th>
        <th>{{ __('a8.to_from') }}</th>
        <th>{{ __('a8.reference_no') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('a8.attachment') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($records as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td><x-ui.badge :tone="$r->type === 'receive' ? 'success' : 'info'" :label="$r->type === 'receive' ? __('ui.receive') : __('ui.dispatch')" /></td>
            <td><div class="ui-cell-title">{{ $r->title }}</div></td>
            <td>{{ $r->party ?: '—' }}</td>
            <td>{{ $r->reference_no ?: '—' }}</td>
            <td>{{ $r->postal_date?->format('d M Y') }}</td>
            <td>
                @if($r->attachment_path)
                    <a href="{{ $r->attachmentUrl() }}" target="_blank" rel="noopener"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ __('a8.file') }}</a>
                @else
                    —
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.postal.show', $r)" view-can="front_office.view"
                    :edit="route('frontoffice.postal.edit', $r)" edit-can="front_office.edit"
                    :delete="route('frontoffice.postal.destroy', $r)" delete-can="front_office.delete"
                    :restore="route('frontoffice.postal.restore', $r->id)"
                    :force="route('frontoffice.postal.force', $r->id)"
                    :trashed="$r->trashed()" :name="$r->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
