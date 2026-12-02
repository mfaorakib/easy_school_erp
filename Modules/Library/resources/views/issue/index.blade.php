@extends('layouts.admin')
@section('title', __('ui.issue_return'))

@section('content')
<x-ui.page-head :title="__('ui.issue_return')">
    <a href="{{ route('library.issue.history') }}" class="btn btn-ghost"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>{{ __('a7.view_full_history') }}</a>
</x-ui.page-head>

@can('library.issue')
    {{-- Narrow the Member dropdown below (a filter bar, not a form that saves anything) --}}
    <div class="card">
        <p class="es-hint">{{ __('a7.filter_members_hint') }}</p>
        <form method="GET" action="{{ route('library.issue.index') }}" class="ui-filter" data-auto-submit>
            <x-form.select name="member_type" :options="['student' => __('a7.student'), 'staff' => __('a7.staff_teacher')]" :value="$memberType" :placeholder="__('a7.member_type').': '.__('ui.all')" />
            <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes')" />
            <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('a7.all_sections')" />
            <x-form.input name="staff_search" :value="$staffSearch" :placeholder="__('a7.staff_search_ph')" />
            <button class="btn btn-sm" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i>{{ __('ui.filter') }}</button>
            @if($memberType || $classId || $sectionId || $staffSearch)
                <a href="{{ route('library.issue.index') }}" class="btn btn-sm btn-ghost"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('kit.reset') }}</a>
            @endif
        </form>
    </div>

    <x-form :action="route('library.issue.store')" :submit="__('ui.issue')">
        <x-form.section :title="__('ui.issue').' — '.__('ui.books')" />
        @foreach(['member_type' => $memberType, 'class_id' => $classId, 'section_id' => $sectionId, 'staff_search' => $staffSearch] as $k => $v)
            @if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <x-form.select name="book_id" :label="__('ui.books')" :options="$books" required col="5" />
        <x-form.select name="library_member_id" :label="__('ui.member')" :options="$members" required col="5" />
        <x-form.input name="due_date" :label="__('a7.due_date')" type="date" :value="$dueHint" :min="now()->toDateString()" :max="now()->addYear()->toDateString()" col="2" />
    </x-form>
@endcan

<x-ui.table :paginator="$open" search trash :title="__('a7.open_loans')">
    <x-slot:head>
        <th>{{ __('ui.books') }}</th>
        <th>{{ __('ui.member') }}</th>
        <th>{{ __('a7.issued') }}</th>
        <th>{{ __('a7.due') }}</th>
        <th class="col-num">{{ __('a7.fine_today') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($open as $i)
        @php $fine = $fines[$i->id] ?? 0; @endphp
        <x-ui.tr :loop="$loop" :row="$i">
            <td><div class="ui-cell-title">{{ $i->book?->title ?? '—' }}</div></td>
            <td>
                <div class="ui-cell-title">{{ $i->member?->user?->name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $i->member?->member_no }}</div>
            </td>
            <td>{{ $i->issue_date?->format('d M Y') }}</td>
            <td>
                {{ $i->due_date?->format('d M Y') }}
                @if($i->is_returned)<div class="ui-cell-sub">{{ __('a7.returned') }}</div>@endif
            </td>
            <td class="col-num">
                @if(! $i->is_returned && $fine > 0)<x-ui.badge tone="danger" :label="number_format($fine, 2)" />@else — @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('library.issue.show', $i)" view-can="library.view"
                    :edit="$i->is_returned ? null : route('library.issue.edit', $i)" edit-can="library.issue"
                    :delete="route('library.issue.destroy', $i)" delete-can="library.delete"
                    :restore="route('library.issue.restore', $i->id)"
                    :force="route('library.issue.force', $i->id)"
                    :trashed="$i->trashed()" :name="($i->book?->title ?? '#'.$i->book_id).' → '.($i->member?->user?->name ?? '#'.$i->library_member_id)">
                    @if(! $i->trashed() && ! $i->is_returned)
                        @can('library.issue')
                            <form method="POST" action="{{ route('library.issue.return', $i) }}" data-confirm="{{ __('a7.confirm_return_book') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.return') }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.return') }}" aria-label="{{ __('ui.return') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>{{ __('ui.return') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
