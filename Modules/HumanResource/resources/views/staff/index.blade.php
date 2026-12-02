@extends('layouts.admin')
@section('title', __('ui.staff'))

@section('content')
<x-ui.page-head :title="__('ui.staff')">
    @can('hr.view')
        @include('partials.export-menu', ['route' => 'hr.staff.export'])
    @endcan
    <x-ui.btn-add :href="route('hr.staff.create')" can="hr.create" />
</x-ui.page-head>

<x-ui.table :paginator="$staff" :search="__('a2.search_staff')" trash selectable
            :bulk="route('hr.staff.bulk')" bulk-can="hr.delete">
    <x-slot:filters>
        <x-form.select name="designation_id" :options="$designations" :value="request('designation_id')" :placeholder="__('a2.all_designations')" />
        <x-form.select name="department_id" :options="$departments" :value="request('department_id')" :placeholder="__('a2.all_departments')" />
        <x-form.select name="status" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :value="request('status')" :placeholder="__('a2.any_status')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a2.role') }}</th>
        <th>{{ __('a2.designation') }}</th>
        <th>{{ __('a2.department') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($staff as $member)
        <x-ui.tr :loop="$loop" :row="$member">
            <td>
                <div class="ui-cell-main">
                    @if($member->photoUrl())
                        <img class="ui-avatar" src="{{ $member->photoUrl() }}" alt="" loading="lazy" style="object-fit:cover">
                    @else
                        <span class="ui-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($member->displayName(), 0, 1)) }}</span>
                    @endif
                    <div>
                        <div class="ui-cell-title">{{ $member->displayName() }}</div>
                        <div class="ui-cell-sub">{{ __('a2.staff_no') }}: {{ $member->staff_no ?: '—' }}</div>
                    </div>
                </div>
            </td>
            <td><x-ui.badge tone="info" :label="$member->user?->getRoleNames()->first() ?? '—'" /></td>
            <td>{{ optional($member->designation)->title ?? '—' }}</td>
            <td>{{ optional($member->department)->name ?? '—' }}</td>
            <td>{{ $member->mobile ?: '—' }}</td>
            <td><x-ui.badge :status="$member->is_active ? 'active' : 'inactive'" :label="$member->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('hr.staff.show', $member)" view-can="hr.view"
                    :edit="route('hr.staff.edit', $member)" edit-can="hr.edit"
                    :delete="route('hr.staff.destroy', $member)" delete-can="hr.delete"
                    :restore="route('hr.staff.restore', $member->id)"
                    :force="route('hr.staff.force', $member->id)"
                    :trashed="$member->trashed()" :name="$member->displayName()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
