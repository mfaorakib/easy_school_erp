@extends('layouts.admin')
@section('title', __('ui.student_leave'))

@section('content')
<x-ui.page-head :title="__('ui.student_leave')" />

<x-ui.table :paginator="$applications" :search="__('a2.search_student_leave')" trash selectable
            :bulk="route('leave.student.bulk')" bulk-can="leave.approve">
    <x-slot:filters>
        <x-form.select name="status" :value="request('status')" :placeholder="__('a2.any_status')"
                       :options="['pending' => __('ui.pending'), 'approved' => __('ui.approved'), 'rejected' => __('ui.rejected')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a2.student') }}</th>
        <th>{{ __('ui.leave_types') }}</th>
        <th>{{ __('ui.from_to') }}</th>
        <th class="col-num">{{ __('ui.days') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($applications as $app)
        @php $pending = $app->isPending() && ! $app->trashed(); @endphp
        <x-ui.tr :loop="$loop" :row="$app">
            <td><div class="ui-cell-title">{{ optional($app->student)->full_name ?? '—' }}</div></td>
            <td>{{ optional($app->type)->name ?? '—' }}</td>
            <td>{{ $app->from_date?->format('d M Y') }} — {{ $app->to_date?->format('d M Y') }}</td>
            <td class="col-num">{{ $app->days }}</td>
            <td>{{ \Illuminate\Support\Str::limit($app->reason, 40) ?: '—' }}</td>
            <td><x-ui.badge :status="$app->status" :label="__('a2.status_'.$app->status)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('leave.student.show', $app)" view-can="leave.approve"
                    :edit="$pending ? route('leave.student.edit', $app) : null" edit-can="leave.approve"
                    :delete="route('leave.student.destroy', $app)" delete-can="leave.approve"
                    :restore="route('leave.student.restore', $app->id)"
                    :force="route('leave.student.force', $app->id)"
                    :trashed="$app->trashed()" :name="optional($app->student)->full_name">
                    @if($pending)
                        <form method="POST" action="{{ route('leave.student.review', $app) }}"
                              data-confirm="{{ __('a2.confirm_approve_leave') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.approve') }}">
                            @csrf
                            <input type="hidden" name="status" value="approved">
                            <button type="submit" class="ui-act is-extra" title="{{ __('ui.approve') }}" aria-label="{{ __('ui.approve') }}"><i class="fa-solid fa-check" aria-hidden="true"></i><span>{{ __('ui.approve') }}</span></button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
