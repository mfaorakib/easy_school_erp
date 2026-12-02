@extends('layouts.admin')
@section('title', __('ui.homework'))

@section('content')
<x-ui.page-head :title="__('ui.homework')">
    <x-ui.btn-add :href="route('homework.homeworks.create')" can="homework.create" />
</x-ui.page-head>

<x-ui.table :paginator="$homeworks" search trash selectable
            :bulk="route('homework.homeworks.bulk')" bulk-can="homework.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a5.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('a5.all_sections')" />
        <x-form.select name="subject_id" :options="$subjects" :value="request('subject_id')" :placeholder="__('a5.all_subjects')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th>{{ __('a5.homework_date') }}</th>
        <th>{{ __('a5.submission') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($homeworks as $h)
        <x-ui.tr :loop="$loop" :row="$h">
            <td><div class="ui-cell-title">{{ $h->title }}</div></td>
            <td>{{ optional($h->schoolClass)->name }}@if($h->section) · {{ $h->section->name }}@endif</td>
            <td>{{ optional($h->subject)->name }}</td>
            <td>{{ optional($h->homework_date)->format('d M Y') }}</td>
            <td>{{ optional($h->submission_date)->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('homework.homeworks.show', $h)" view-can="homework.view"
                    :edit="route('homework.homeworks.edit', $h)" edit-can="homework.edit"
                    :delete="route('homework.homeworks.destroy', $h)" delete-can="homework.delete"
                    :restore="route('homework.homeworks.restore', $h->id)"
                    :force="route('homework.homeworks.force', $h->id)"
                    :trashed="$h->trashed()" :name="$h->title">
                    @can('homework.evaluate')
                        @unless($h->trashed())
                            <a href="{{ route('homework.evaluate.index', ['homework_id' => $h->id]) }}" class="ui-act is-extra" title="{{ __('ui.homework_evaluation') }}"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i><span>{{ __('ui.homework_evaluation') }}</span></a>
                        @endunless
                    @endcan
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
