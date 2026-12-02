@extends('layouts.admin')
@section('title', __('ui.qb_chapters'))

@section('content')
<x-ui.page-head :title="$chapter->name" :subtitle="__('ui.qb_chapters')" :back="route('qb.chapters.index')">
    @can('qbank.create')
        <a href="{{ route('qb.questions.create', ['qb_chapter_id' => $chapter->id]) }}" class="btn btn-ghost"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.qb_questions') }}</a>
    @endcan
    @can('qbank.edit')
        <a href="{{ route('qb.chapters.edit', $chapter) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $chapter->name }}</dd></div>
    <div><dt>{{ __('ui.classes') }}</dt><dd>{{ $chapter->schoolClass->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.subjects') }}</dt><dd>{{ $chapter->subject->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.qb_questions') }}</dt><dd>{{ $questions->total() }}</dd></div>
</x-ui.detail>

<x-ui.table :paginator="$questions" :title="__('ui.qb_questions')">
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.qb_marks') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>{{ \Illuminate\Support\Str::limit($q->question_text, 90) }}</td>
            <td><x-ui.badge tone="info" :label="strtoupper(str_replace('_', '/', $q->type))" /></td>
            <td class="col-num">{{ $q->marks }}</td>
            <td>
                @if($q->isPendingReview())<x-ui.badge tone="warning" :label="__('ui.pending_review')" />@else<x-ui.badge tone="success" :label="__('ui.approved')" />@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('qb.questions.show', $q)" view-can="qbank.view" :edit="route('qb.questions.edit', $q)" edit-can="qbank.edit" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
