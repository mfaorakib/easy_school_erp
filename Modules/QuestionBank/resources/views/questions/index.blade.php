@extends('layouts.admin')
@section('title', __('ui.qb_questions'))

@section('content')
<x-ui.page-head :title="__('ui.qb_questions')">
    @can('qbank.view')
        <a href="{{ route('qb.uploads.index') }}" class="btn btn-ghost"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>{{ __('ui.qb_ai_generate') }}</a>
    @endcan
    @can('qbank.create')
        <a href="{{ route('qb.questions.create', array_filter(['qb_chapter_id' => $chapterId])) }}" class="btn"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.table :paginator="$questions" search trash selectable
            :bulk="route('qb.questions.bulk')" bulk-can="qbank.delete">
    <x-slot:filters>
        <x-form.select name="qb_chapter_id" :value="request('qb_chapter_id')" :placeholder="__('ui.qb_chapters')" :options="$chapters" />
        <x-form.select name="type" :value="request('type')" :placeholder="__('ui.type')"
                       :options="['mcq' => 'MCQ', 'true_false' => __('ui.true_false'), 'theory' => __('ui.theory')]" />
        <x-form.select name="status" :value="request('status')" :placeholder="__('ui.status')"
                       :options="['approved' => __('ui.approved'), 'pending' => __('ui.pending_review')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.question') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.qb_marks') }}</th>
        <th>{{ __('ui.qb_difficulty') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($questions as $q)
        <x-ui.tr :loop="$loop" :row="$q">
            <td>
                <div class="ui-cell-title">{{ \Illuminate\Support\Str::limit($q->question_text, 90) }}</div>
                <div class="ui-cell-sub">{{ $q->chapter?->name }}</div>
            </td>
            <td><x-ui.badge tone="info" :label="strtoupper(str_replace('_', '/', $q->type))" /></td>
            <td class="col-num">{{ $q->marks }}</td>
            <td>{{ ucfirst($q->difficulty) }}</td>
            <td>
                @if($q->isPendingReview())
                    <x-ui.badge tone="warning" :label="__('ui.pending_review')" />
                @else
                    <x-ui.badge tone="success" :label="__('ui.approved')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('qb.questions.show', $q)" view-can="qbank.view"
                    :edit="route('qb.questions.edit', $q)" edit-can="qbank.edit"
                    :delete="route('qb.questions.destroy', $q)" delete-can="qbank.delete"
                    :restore="route('qb.questions.restore', $q->id)"
                    :force="route('qb.questions.force', $q->id)"
                    :trashed="$q->trashed()" :name="\Illuminate\Support\Str::limit($q->question_text, 40)">
                    @if(! $q->trashed() && $q->isPendingReview())
                        @can('qbank.edit')
                            <form method="POST" action="{{ route('qb.questions.approve', $q) }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.approve') }}" aria-label="{{ __('ui.approve') }}"><i class="fa-solid fa-check" aria-hidden="true"></i><span>{{ __('ui.approve') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
