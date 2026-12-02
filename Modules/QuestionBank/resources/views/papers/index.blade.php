@extends('layouts.admin')
@section('title', __('ui.qb_papers'))

@section('content')
<x-ui.page-head :title="__('ui.qb_papers')">
    @can('qbank.view')
        <a href="{{ route('qb.paperTemplate.edit') }}" class="btn btn-ghost"><i class="fa-solid fa-palette" aria-hidden="true"></i>{{ __('ui.paper_design') }}</a>
    @endcan
    <x-ui.btn-add :href="route('qb.papers.create')" can="qbank.create" :label="__('ui.qb_create_paper')" />
</x-ui.page-head>

<x-ui.table :paginator="$papers" search trash selectable
            :bulk="route('qb.papers.bulk')" bulk-can="qbank.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :value="request('class_id')" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="subject_id" :value="request('subject_id')" :placeholder="__('ui.subjects')" :options="$subjects" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.classes') }}</th>
        <th>{{ __('ui.subjects') }}</th>
        <th class="col-num">{{ __('ui.qb_total_marks') }}</th>
        <th class="col-num">{{ __('ui.qb_questions') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($papers as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td>
                <div class="ui-cell-title">{{ $p->name }}</div>
                @if($p->exam_date)<div class="ui-cell-sub">{{ $p->exam_date->format('d M Y') }}</div>@endif
            </td>
            <td>{{ $p->schoolClass->name ?? '—' }}</td>
            <td>{{ $p->subject->name ?? '—' }}</td>
            <td class="col-num">{{ $p->total_marks }}</td>
            <td class="col-num">{{ $p->questions_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('qb.papers.show', $p)" view-can="qbank.view"
                    :edit="route('qb.papers.edit', $p)" edit-can="qbank.edit"
                    :delete="route('qb.papers.destroy', $p)" delete-can="qbank.delete"
                    :restore="route('qb.papers.restore', $p->id)"
                    :force="route('qb.papers.force', $p->id)"
                    :trashed="$p->trashed()" :name="$p->name">
                    @unless($p->trashed())
                        @can('qbank.view')
                            <a href="{{ route('qb.papers.print', $p) }}" target="_blank" rel="noopener" class="ui-act is-extra" title="{{ __('ui.print') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('ui.print') }}</span></a>
                            <a href="{{ route('qb.papers.pdf', $p) }}" target="_blank" rel="noopener" class="ui-act is-extra" title="{{ __('ui.download_pdf') }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>{{ __('ui.download_pdf') }}</span></a>
                        @endcan
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
