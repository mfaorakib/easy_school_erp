@extends('layouts.admin')
@section('title', __('ui.leave_applications'))

@section('content')
<x-ui.page-head :title="__('ui.leave_applications')">
    <x-ui.btn-add :href="route('leave.applications.create')" :label="__('ui.apply_leave')" can="leave.apply" />
</x-ui.page-head>

<x-ui.table :paginator="$applications" :search="$manager ? __('a2.search_leave') : true" :trash="$manager" :selectable="$manager"
            :bulk="$manager ? route('leave.applications.bulk') : null" bulk-can="leave.approve">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a2.any_status')"
                       :options="['pending' => __('ui.pending'), 'approved' => __('ui.approved'), 'rejected' => __('ui.rejected')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('a2.type') }}</th>
        <th>{{ __('ui.from_to') }}</th>
        <th class="col-num">{{ __('ui.days') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($applications as $a)
        @php
            $own = $a->staff_id === $ownStaffId;
            $pending = $a->isPending();
            $canEdit = $pending && ($manager || $own);
            $canDelete = $manager || ($own && $pending);
        @endphp
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ optional($a->staff)->displayName() ?? '—' }}</div></td>
            <td>{{ optional($a->type)->name ?? '—' }}</td>
            <td>{{ $a->from_date?->format('d M Y') }} — {{ $a->to_date?->format('d M Y') }}</td>
            <td class="col-num">{{ $a->days }}</td>
            <td><x-ui.badge :status="$a->status" :label="__('a2.status_'.$a->status)" /></td>
            <td>{{ \Illuminate\Support\Str::limit($a->reason, 40) ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('leave.applications.show', $a)" view-can="leave.view"
                    :edit="$canEdit ? route('leave.applications.edit', $a) : null" edit-can="leave.apply"
                    :delete="$canDelete ? route('leave.applications.destroy', $a) : null" delete-can="leave.apply"
                    :restore="route('leave.applications.restore', $a->id)" restore-can="leave.approve"
                    :force="route('leave.applications.force', $a->id)" force-can="leave.approve"
                    :trashed="$a->trashed()" :name="optional($a->staff)->displayName()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
