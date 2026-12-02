@extends('layouts.admin')
@section('title', __('ui.contents'))

@section('content')
<x-ui.page-head :title="__('ui.contents')">
    <x-ui.btn-add :href="route('downloadcenter.contents.create')" can="download_center.create" />
</x-ui.page-head>

<x-ui.table :paginator="$contents" :search="__('a9.search_contents')" trash selectable
            :bulk="route('downloadcenter.contents.bulk')" bulk-can="download_center.delete">
    <x-slot:filters>
        <x-form.select name="content_type_id" :options="$types" :value="request('content_type_id')" :placeholder="__('a9.all_types')" />
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a9.all_classes')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a9.title') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('a9.class_section') }}</th>
        <th>{{ __('ui.audience') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($contents as $content)
        @php
            $link = $content->link();
            $state = ! $content->is_published ? 'draft'
                : ($content->publish_date && $content->publish_date->isFuture() ? 'scheduled' : 'published');
        @endphp
        <x-ui.tr :loop="$loop" :row="$content">
            <td>
                <div class="ui-cell-title">{{ $content->title }}</div>
                @if($content->description)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($content->description, 80) }}</div>@endif
            </td>
            <td>{{ $content->type?->name ?: '—' }}</td>
            <td>
                @if($content->class_id || $content->section_id)
                    {{ $content->schoolClass?->name ?: __('a9.any') }} / {{ $content->section?->name ?: __('a9.any') }}
                @else
                    {{ __('a9.all') }}
                @endif
            </td>
            <td>
                @forelse($content->audiences ?? [] as $audience)
                    <x-ui.badge tone="info" :label="__('a9.aud_'.$audience)" />
                @empty
                    <x-ui.badge tone="info" :label="__('a9.aud_all')" />
                @endforelse
            </td>
            <td><x-ui.badge :status="$state" :label="__('a9.state_'.$state)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('downloadcenter.contents.show', $content)" view-can="download_center.view"
                    :edit="route('downloadcenter.contents.edit', $content)" edit-can="download_center.edit"
                    :delete="route('downloadcenter.contents.destroy', $content)" delete-can="download_center.delete"
                    :restore="route('downloadcenter.contents.restore', $content->id)"
                    :force="route('downloadcenter.contents.force', $content->id)"
                    :trashed="$content->trashed()" :name="$content->title">
                    @if($link && ! $content->trashed())
                        <a href="{{ $link }}" class="ui-act is-extra" title="{{ __('a9.open') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span>{{ __('a9.open') }}</span></a>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
