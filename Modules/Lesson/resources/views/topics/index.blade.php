@extends('layouts.admin')
@section('title', __('a5.lesson_topics'))

@section('content')
<x-ui.page-head :title="__('a5.lesson_topics')" :subtitle="$lesson ? $lesson->title.' · '.$lesson->progress().'%' : null">
    @if($lesson)
        <x-ui.btn-add :href="route('lesson.topics.create', ['lesson_id' => $lesson->id])" can="lesson.create" :label="__('a5.add_topic')" />
    @endif
</x-ui.page-head>

<x-ui.table :paginator="$topics" search :trash="(bool) $lesson" :selectable="(bool) $lesson"
            :bulk="route('lesson.topics.bulk')" bulk-can="lesson.delete" :empty="$lesson ? null : __('a5.pick_lesson')">
    <x-slot:filters>
        <x-form.select name="lesson_id" :options="$lessons" :value="$lesson?->id" :placeholder="__('a5.pick_lesson_short')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a5.title') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('a5.completed_on') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($topics as $topic)
        <x-ui.tr :loop="$loop" :row="$topic">
            <td><div class="ui-cell-title">{{ $topic->title }}</div></td>
            <td><x-ui.badge :tone="$topic->is_complete ? 'success' : 'warning'">{{ $topic->is_complete ? __('a5.complete') : __('a5.pending') }}</x-ui.badge></td>
            <td>{{ $topic->completed_on ? $topic->completed_on->format('d M Y') : '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('lesson.topics.show', $topic)" view-can="lesson.view"
                    :edit="route('lesson.topics.edit', $topic)" edit-can="lesson.edit"
                    :delete="route('lesson.topics.destroy', $topic)" delete-can="lesson.delete"
                    :restore="route('lesson.topics.restore', $topic->id)"
                    :force="route('lesson.topics.force', $topic->id)"
                    :trashed="$topic->trashed()" :name="$topic->title">
                    @can('lesson.edit')
                        @unless($topic->trashed())
                            <form method="POST" action="{{ route('lesson.topics.toggle', $topic) }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ $topic->is_complete ? __('a5.undo') : __('a5.mark_done') }}">
                                    <i class="fa-solid {{ $topic->is_complete ? 'fa-rotate-left' : 'fa-check' }}" aria-hidden="true"></i><span>{{ $topic->is_complete ? __('a5.undo') : __('a5.mark_done') }}</span>
                                </button>
                            </form>
                        @endunless
                    @endcan
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
