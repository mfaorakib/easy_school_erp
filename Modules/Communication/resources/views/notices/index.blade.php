@extends('layouts.admin')
@section('title', __('ui.notice_board'))

@section('content')
<x-ui.page-head :title="__('ui.notice_board')">
    <x-ui.btn-add :href="route('communication.notices.create')" can="communication.notices" />
</x-ui.page-head>

<x-ui.table :paginator="$notices" :search="__('a9.search_notices')" trash selectable
            :bulk="route('communication.notices.bulk')" bulk-can="communication.notices">
    <x-slot:filters>
        <x-form.select name="published" :options="['1' => __('ui.published'), '0' => __('a9.draft')]"
                       :value="request('published')" :placeholder="__('a9.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a9.title') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.audience') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($notices as $notice)
        @php
            $state = ! $notice->is_published ? 'draft'
                : ($notice->publish_date && $notice->publish_date->isFuture() ? 'scheduled' : 'published');
        @endphp
        <x-ui.tr :loop="$loop" :row="$notice">
            <td>
                <div class="ui-cell-title">{{ $notice->title }}</div>
                @if($notice->description)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($notice->description, 80) }}</div>@endif
            </td>
            <td>{{ $notice->notice_date?->format('d M Y') ?? '—' }}</td>
            <td>
                @foreach($notice->audiences ?? [] as $audience)
                    <x-ui.badge tone="info" :label="__('a9.aud_'.$audience)" />
                @endforeach
            </td>
            <td><x-ui.badge :status="$state" :label="__('a9.state_'.$state)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('communication.notices.show', $notice)" view-can="communication.notices"
                    :edit="route('communication.notices.edit', $notice)" edit-can="communication.notices"
                    :delete="route('communication.notices.destroy', $notice)" delete-can="communication.notices"
                    :restore="route('communication.notices.restore', $notice->id)"
                    :force="route('communication.notices.force', $notice->id)"
                    :trashed="$notice->trashed()" :name="$notice->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
