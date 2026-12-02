@extends('layouts.admin')
@section('title', __('ui.resignations'))

@section('content')
<x-ui.page-head :title="__('ui.resignations')">
    <x-ui.btn-add :href="route('hr.resignations.create')" can="hr.create" />
</x-ui.page-head>

<x-ui.table :paginator="$resignations" :search="__('a2.search_staff')" trash selectable
            :bulk="route('hr.resignations.bulk')" bulk-can="hr.delete">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a2.any_status')"
                       :options="['pending' => __('ui.pending'), 'approved' => __('ui.approved'), 'rejected' => __('ui.rejected')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('ui.intended_last_day') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('ui.reviewed_by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($resignations as $a)
        @php $pending = $a->status === 'pending' && ! $a->trashed(); @endphp
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ optional($a->staff)->displayName() ?? '—' }}</div></td>
            <td>{{ $a->intended_last_day?->format('d M Y') }}</td>
            <td>{{ \Illuminate\Support\Str::limit($a->reason, 60) ?: '—' }}</td>
            <td><x-ui.badge :status="$a->status" :label="__('a2.status_'.$a->status)" /></td>
            <td>{{ optional($a->reviewer)->name ?? '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('hr.resignations.show', $a)" view-can="hr.view"
                    :edit="$pending ? route('hr.resignations.edit', $a) : null" edit-can="hr.edit"
                    :delete="$a->status === 'approved' ? null : route('hr.resignations.destroy', $a)" delete-can="hr.delete"
                    :restore="route('hr.resignations.restore', $a->id)"
                    :force="route('hr.resignations.force', $a->id)"
                    :trashed="$a->trashed()" :name="optional($a->staff)->displayName()">
                    @if($pending)
                        @can('hr.edit')
                            <form method="POST" action="{{ route('hr.resignations.review', $a) }}"
                                  data-confirm="{{ __('a2.confirm_approve_resignation') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.approve') }}">
                                @csrf
                                <input type="hidden" name="status" value="approved">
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
