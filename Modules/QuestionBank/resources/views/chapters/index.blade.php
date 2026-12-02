@extends('layouts.admin')
@section('title', __('ui.qb_chapters'))

@section('content')
<x-ui.page-head :title="__('ui.qb_chapters')">
    @can('qbank.view')
        <a href="{{ route('qb.settings.edit') }}" class="btn btn-ghost"><i class="fa-solid fa-gear" aria-hidden="true"></i>{{ __('ui.settings') }}</a>
    @endcan
    <x-ui.btn-add :href="route('qb.chapters.create')" can="qbank.create" />
</x-ui.page-head>

<x-ui.table :paginator="$chapters" search trash selectable
            :bulk="route('qb.chapters.bulk')" bulk-can="qbank.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :value="request('class_id')" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="subject_id" :value="request('subject_id')" :placeholder="__('ui.subjects')" :options="$subjects" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th class="col-num">{{ __('ui.qb_questions') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($chapters as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->name }}</div></td>
            <td>{{ $c->schoolClass->name ?? '—' }}</td>
            <td>{{ $c->subject->name ?? '—' }}</td>
            <td class="col-num">{{ $c->questions_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('qb.chapters.show', $c)" view-can="qbank.view"
                    :edit="route('qb.chapters.edit', $c)" edit-can="qbank.edit"
                    :delete="route('qb.chapters.destroy', $c)" delete-can="qbank.delete"
                    :restore="route('qb.chapters.restore', $c->id)"
                    :force="route('qb.chapters.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
