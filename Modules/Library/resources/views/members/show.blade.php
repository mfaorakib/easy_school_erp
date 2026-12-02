@extends('layouts.admin')
@section('title', __('ui.library_members'))

@section('content')
<x-ui.page-head :title="$member->user?->name ?? $member->member_no" :subtitle="__('ui.library_members')" :back="route('library.members.index')">
    @can('library.edit')
        <a href="{{ route('library.members.edit', $member) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.member_no') }}</dt><dd>{{ $member->member_no ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $member->user?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.type') }}</dt><dd>{{ $member->type === 'student' ? __('a7.student') : __('a7.staff') }}</dd></div>
    <div><dt>{{ __('a7.joined_on') }}</dt><dd>{{ $member->joined_on?->format('d M Y') ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$member->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :paginator="$loans" :title="__('a7.loans_of_member')">
    <x-slot:head>
        <th>{{ __('a7.title') }}</th>
        <th>{{ __('a7.issued') }}</th>
        <th>{{ __('a7.due') }}</th>
        <th>{{ __('ui.status') }}</th>
    </x-slot:head>
    @foreach($loans as $l)
        <x-ui.tr :loop="$loop" :row="$l">
            <td><div class="ui-cell-title">{{ $l->book?->title ?? '—' }}</div></td>
            <td>{{ $l->issue_date?->format('d M Y') }}</td>
            <td>{{ $l->due_date?->format('d M Y') }}</td>
            <td>
                @if($l->is_returned)
                    <x-ui.badge tone="success" :label="__('a7.returned')" />
                @else
                    <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
