@extends('layouts.admin')
@section('title', __('ui.visitors'))

@section('content')
<x-ui.page-head :title="__('ui.visitors')">
    <x-ui.btn-add :href="route('frontoffice.visitors.create')" can="front_office.create" />
</x-ui.page-head>

<x-ui.table :paginator="$visitors" search trash selectable
            :bulk="route('frontoffice.visitors.bulk')" bulk-can="front_office.delete">
    <x-slot:filters>
        <x-form.select name="presence" :value="request('presence')" :placeholder="__('a8.all_visitors')"
                       :options="['in' => __('ui.in_premises'), 'out' => __('ui.checked_out')]" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.purpose') }}</th>
        <th>{{ __('ui.to_meet') }}</th>
        <th>{{ __('ui.visit_date') }}</th>
        <th>{{ __('a8.in_out') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($visitors as $v)
        <x-ui.tr :loop="$loop" :row="$v">
            <td><div class="ui-cell-title">{{ $v->name }}</div><div class="ui-cell-sub">{{ $v->phone ?: '—' }}</div></td>
            <td>{{ $v->purpose ?: '—' }}</td>
            <td>{{ $v->to_meet ?: '—' }}</td>
            <td>{{ $v->visit_date?->format('d M Y') }}</td>
            <td>{{ $v->in_time ? substr($v->in_time, 0, 5) : '—' }} → {{ $v->out_time ? substr($v->out_time, 0, 5) : '—' }}</td>
            <td><x-ui.badge :tone="$v->isCheckedOut() ? 'muted' : 'success'" :label="$v->isCheckedOut() ? __('ui.checked_out') : __('ui.in_premises')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('frontoffice.visitors.show', $v)" view-can="front_office.view"
                    :edit="route('frontoffice.visitors.edit', $v)" edit-can="front_office.edit"
                    :delete="route('frontoffice.visitors.destroy', $v)" delete-can="front_office.delete"
                    :restore="route('frontoffice.visitors.restore', $v->id)"
                    :force="route('frontoffice.visitors.force', $v->id)"
                    :trashed="$v->trashed()" :name="$v->name">
                    @if(! $v->trashed() && ! $v->isCheckedOut())
                        @can('front_office.edit')
                            <form method="POST" action="{{ route('frontoffice.visitors.checkout', $v) }}">
                                @csrf<button type="submit" class="ui-act is-extra" title="{{ __('ui.check_out') }}" aria-label="{{ __('ui.check_out') }}"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span>{{ __('ui.check_out') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
