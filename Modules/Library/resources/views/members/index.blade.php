@extends('layouts.admin')
@section('title', __('ui.library_members'))

@section('content')
<x-ui.page-head :title="__('ui.library_members')">
    <x-ui.btn-add :href="route('library.members.create')" can="library.create" />
</x-ui.page-head>

<x-ui.table :paginator="$members" search trash selectable
            :bulk="route('library.members.bulk')" bulk-can="library.delete">
    <x-slot:filters>
        <x-form.select name="type" :options="['student' => __('a7.student'), 'staff' => __('a7.staff')]" :value="request('type')" :placeholder="__('ui.type').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a7.member_no') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('a7.books_out') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($members as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td>{{ $m->member_no ?: '—' }}</td>
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($m->user?->name ?? '?', 0, 1)) }}</span>
                    <div>
                        <div class="ui-cell-title">{{ $m->user?->name ?? '—' }}</div>
                        <div class="ui-cell-sub">{{ $m->user?->email ?? $m->user?->username }}</div>
                    </div>
                </div>
            </td>
            <td><x-ui.badge tone="info" :label="$m->type === 'student' ? __('a7.student') : __('a7.staff')" /></td>
            <td class="col-num">{{ $m->open_issues_count }}</td>
            <td><x-ui.badge :status="$m->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('library.members.show', $m)" view-can="library.view"
                    :edit="route('library.members.edit', $m)" edit-can="library.edit"
                    :delete="route('library.members.destroy', $m)" delete-can="library.delete"
                    :restore="route('library.members.restore', $m->id)"
                    :force="route('library.members.force', $m->id)"
                    :trashed="$m->trashed()" :name="$m->user?->name ?? $m->member_no" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
