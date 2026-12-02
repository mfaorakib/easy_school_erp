@extends('layouts.admin')
@section('title', __('ui.assign_shifts'))

@section('content')
<x-ui.page-head :title="__('ui.assign_shifts')" :back="route('leave.shifts.index')" />

<x-ui.table :paginator="$staff" :search="__('a2.search_staff')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a2.current_shift') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($staff as $s)
        @php $current = optional($assigned->get($s->id))->shift; @endphp
        <x-ui.tr :loop="$loop" :row="$s">
            <td>
                <div class="ui-cell-title">{{ $s->displayName() }}</div>
                <div class="ui-cell-sub">{{ __('a2.staff_no') }}: {{ $s->staff_no ?: '—' }}</div>
            </td>
            <td>
                @if($current)
                    <x-ui.badge tone="info" :label="$current->name.' · '.$current->timeLabel()" />
                @else
                    <x-ui.badge tone="muted" :label="__('a2.no_shift')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('hr.staff.show', $s)" view-can="hr.view"
                    :edit="route('leave.shifts.assign.edit', $s)" edit-can="leave.shifts.manage"
                    :name="$s->displayName()">
                    @if($current)
                        {{-- Taking a shift away is "no shift", not a trashed record — so its own button and wording. --}}
                        <form method="POST" action="{{ route('leave.shifts.assign.destroy', $s) }}"
                              data-confirm="{{ __('a2.confirm_unassign', ['name' => $s->displayName()]) }}" data-confirm-ok="{{ __('a2.unassign') }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="ui-act is-delete" title="{{ __('a2.unassign') }}" aria-label="{{ __('a2.unassign') }}"><i class="fa-solid fa-user-slash" aria-hidden="true"></i><span>{{ __('a2.unassign') }}</span></button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
