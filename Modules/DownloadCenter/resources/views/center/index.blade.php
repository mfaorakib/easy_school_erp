@extends('layouts.admin')
@section('title', __('ui.download_center'))

@section('content')
<x-ui.page-head :title="__('ui.download_center')" :subtitle="__('a9.center_subtitle')" />

<x-ui.table :paginator="$contents" :search="__('a9.search_contents')">
    <x-slot:filters>
        <x-form.select name="content_type_id" :options="$types" :value="request('content_type_id')" :placeholder="__('a9.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a9.title') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('a9.class_section') }}</th>
        <th>{{ __('a9.published_on') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($contents as $content)
        @php $link = $content->link(); @endphp
        <x-ui.tr :loop="$loop" :row="$content">
            <td>
                <div class="ui-cell-title">{{ $content->title }}</div>
                @if($content->description)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($content->description, 100) }}</div>@endif
            </td>
            <td>@if($content->type)<x-ui.badge tone="info" :label="$content->type->name" />@else — @endif</td>
            <td>
                @if($content->schoolClass)
                    {{ $content->schoolClass->name }}@if($content->section) / {{ $content->section->name }}@endif
                @else
                    {{ __('a9.all') }}
                @endif
            </td>
            <td>{{ $content->publish_date?->format('d M Y') ?? '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions>
                    @if($link)
                        <a href="{{ $link }}" class="ui-act is-extra" title="{{ __('a9.download') }}" @if($content->external_url) target="_blank" rel="noopener" @endif>
                            <i class="fa-solid {{ $content->external_url ? 'fa-arrow-up-right-from-square' : 'fa-download' }}" aria-hidden="true"></i><span>{{ $content->external_url ? __('a9.open') : __('a9.download') }}</span>
                        </a>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
