@extends('layouts.admin')
@section('title', __('a7.issue_items'))

@section('content')
<x-ui.page-head :title="__('a7.issue_items')" :subtitle="__('a7.issue_sub')">
    <x-ui.btn-add :href="route('inventory.issue.create')" :label="__('a7.issue_items')" can="inventory.edit" />
</x-ui.page-head>

<x-ui.table :paginator="$issues" search trash>
    <x-slot:filters>
        <x-form.select name="item_id" :options="$itemOptions" :value="request('item_id')" :placeholder="__('a7.all_items')" />
        <x-form.select name="status" :options="['open' => __('a7.not_returned'), 'returned' => __('a7.returned')]" :value="request('status')" :placeholder="__('a7.any_status')" />
        <x-form.input type="date" name="from" :value="request('from')" :title="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="request('to')" :title="__('ui.to_date')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a7.item') }}</th>
        <th>{{ __('a7.issued_to') }}</th>
        <th class="col-num">{{ __('ui.quantity') }}</th>
        <th>{{ __('a7.issue_date') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($issues as $i)
        <x-ui.tr :loop="$loop" :row="$i">
            <td>
                <div class="ui-cell-title">{{ $i->item?->name ?? '—' }}</div>
                @if($i->note)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($i->note, 60) }}</div>@endif
            </td>
            <td>{{ $i->issuedTo?->name ?? '—' }}</td>
            <td class="col-num">{{ $i->quantity }}</td>
            <td>{{ $i->issue_date?->format('d M Y') }}</td>
            <td>
                @if($i->is_returned)
                    <x-ui.badge tone="success" :label="__('a7.returned')" />
                    @if($i->return_date)<div class="ui-cell-sub">{{ $i->return_date->format('d M Y') }}</div>@endif
                @else
                    <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('inventory.issue.show', $i)" view-can="inventory.view"
                    :edit="route('inventory.issue.edit', $i)" edit-can="inventory.edit"
                    :delete="route('inventory.issue.destroy', $i)" delete-can="inventory.delete"
                    :restore="route('inventory.issue.restore', $i->id)"
                    :force="route('inventory.issue.force', $i->id)"
                    :trashed="$i->trashed()" :name="($i->item?->name ?? '#'.$i->item_id).' × '.$i->quantity">
                    @if(! $i->trashed() && ! $i->is_returned)
                        @can('inventory.edit')
                            <form method="POST" action="{{ route('inventory.issue.return', $i) }}" data-confirm="{{ __('a7.confirm_return') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.return') }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.return') }}" aria-label="{{ __('ui.return') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>{{ __('ui.return') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
