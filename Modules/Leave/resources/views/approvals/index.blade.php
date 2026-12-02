@extends('layouts.admin')
@section('title', __('ui.approvals'))

@section('content')
<x-ui.page-head :title="__('ui.approvals')" :subtitle="__('a2.pending_leave_subtitle')" />

<x-ui.table :paginator="$pending" :search="__('a2.search_leave')" :empty="__('a2.no_pending_leave')">
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('ui.leave_types') }}</th>
        <th>{{ __('ui.from_to') }}</th>
        <th class="col-num">{{ __('ui.days') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($pending as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ optional($a->staff)->displayName() ?? '—' }}</div></td>
            <td>{{ optional($a->type)->name ?? '—' }}</td>
            <td>{{ $a->from_date?->format('d M Y') }} — {{ $a->to_date?->format('d M Y') }}</td>
            <td class="col-num">{{ $a->days }}</td>
            <td>{{ \Illuminate\Support\Str::limit($a->reason, 40) ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('leave.approvals.show', $a)" view-can="leave.approve" :name="optional($a->staff)->displayName()">
                    <form method="POST" action="{{ route('leave.approvals.review', $a) }}"
                          data-confirm="{{ __('a2.confirm_approve_leave') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.approve') }}">
                        @csrf
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="ui-act is-extra" title="{{ __('ui.approve') }}" aria-label="{{ __('ui.approve') }}"><i class="fa-solid fa-check" aria-hidden="true"></i><span>{{ __('ui.approve') }}</span></button>
                    </form>
                    <a href="{{ route('leave.approvals.show', $a) }}#review" class="ui-act is-extra" title="{{ __('ui.reject') }}" aria-label="{{ __('ui.reject') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span>{{ __('ui.reject') }}</span></a>
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
