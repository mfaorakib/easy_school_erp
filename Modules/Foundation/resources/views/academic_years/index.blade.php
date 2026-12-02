@extends('layouts.admin')
@section('title', __('ui.academic_years'))

@section('content')
<x-ui.page-head :title="__('ui.academic_years')">
    <x-ui.btn-add :href="route('foundation.academic-years.create')" can="settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$years" search trash selectable
            :bulk="route('foundation.academic-years.bulk')" bulk-can="settings.manage">
    <x-slot:head>
        <th>{{ __('a1.title') }}</th>
        <th class="col-num">{{ __('a1.year') }}</th>
        <th>{{ __('ui.from') }}</th>
        <th>{{ __('ui.to') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($years as $year)
        <x-ui.tr :loop="$loop" :row="$year">
            <td><div class="ui-cell-title">{{ $year->title }}</div></td>
            <td class="col-num">{{ $year->year }}</td>
            <td>{{ optional($year->start_date)->format('d M Y') }}</td>
            <td>{{ optional($year->end_date)->format('d M Y') }}</td>
            <td>
                <x-ui.badge :status="$year->is_active ? 'active' : 'inactive'" :label="$year->is_active ? __('ui.active') : __('ui.inactive')" />
                @unless(in_array($year->id, $withStructure, true))
                    <x-ui.badge tone="muted" :label="__('a1.no_classes')" title="{{ __('a1.no_classes_hint') }}" />
                @endunless
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('foundation.academic-years.show', $year)" view-can="settings.view"
                    :edit="route('foundation.academic-years.edit', $year)" edit-can="settings.manage"
                    :delete="route('foundation.academic-years.destroy', $year)" delete-can="settings.manage"
                    :restore="route('foundation.academic-years.restore', $year->id)"
                    :force="route('foundation.academic-years.force', $year->id)"
                    :trashed="$year->trashed()" :name="$year->title">
                    @can('settings.manage')
                        @if(! $year->is_active && ! $year->trashed())
                            <form method="POST" action="{{ route('foundation.academic-years.activate', $year) }}"
                                  data-confirm="{{ __('a1.year_activate_confirm', ['name' => $year->title]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('a1.activate') }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ __('a1.activate') }}" aria-label="{{ __('a1.activate') }}"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span>{{ __('a1.activate') }}</span></button>
                            </form>
                        @endif
                    @endcan
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
