@extends('layouts.admin')
@section('title', __('ui.salary_advances'))

@section('content')
<x-ui.page-head :title="__('ui.salary_advances')" />

<x-ui.table :paginator="$advances" search trash>
    <x-slot:filters>
        <x-form.select name="status" :value="$status" :placeholder="__('ui.status')"
                       :options="['pending' => __('a3.status_pending'), 'approved' => __('a3.status_approved'), 'rejected' => __('a3.status_rejected')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th class="col-num">{{ __('ui.recovered') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($advances as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-title">{{ $a->staff?->displayName() ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $a->requested_at?->format('d M Y') }}</div>
            </td>
            <td class="col-num">{{ number_format($a->amount, 2) }}</td>
            <td>{{ \Illuminate\Support\Str::limit($a->reason, 60) ?: '—' }}</td>
            <td class="col-num">{{ number_format($a->recovered_amount, 2) }}</td>
            <td><x-ui.badge :status="$a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('payroll.advances.show', $a)" view-can="payroll.view"
                    :edit="route('payroll.advances.edit', $a)" edit-can="payroll.edit"
                    :delete="route('payroll.advances.destroy', $a)" delete-can="payroll.delete"
                    :restore="route('payroll.advances.restore', $a->id)"
                    :force="route('payroll.advances.force', $a->id)"
                    :trashed="$a->trashed()" :name="($a->staff?->displayName() ?? '').' — '.number_format($a->amount, 2)">
                    @if($a->status === 'pending' && ! $a->trashed())
                        @can('payroll.edit')
                            <form method="POST" action="{{ route('payroll.advances.review', $a) }}" data-confirm="{{ __('a3.confirm_approve_advance') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.approve') }}">
                                @csrf
                                <input type="hidden" name="status" value="approved">
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.approve') }}" aria-label="{{ __('ui.approve') }}"><i class="fa-solid fa-check" aria-hidden="true"></i><span>{{ __('ui.approve') }}</span></button>
                            </form>
                            <form method="POST" action="{{ route('payroll.advances.review', $a) }}" data-confirm="{{ __('a3.confirm_reject_advance') }}" data-confirm-ok="{{ __('ui.reject') }}">
                                @csrf
                                <input type="hidden" name="status" value="rejected">
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.reject') }}" aria-label="{{ __('ui.reject') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span>{{ __('ui.reject') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
