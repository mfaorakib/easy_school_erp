@extends('layouts.admin')
@section('title', __('ui.account_heads'))

@section('content')
<x-ui.page-head :title="__('ui.account_heads')">
    <x-ui.btn-add :href="route('accounting.heads.create')" can="accounting.create" />
</x-ui.page-head>

<x-ui.table :paginator="$heads" search trash selectable
            :bulk="route('accounting.heads.bulk')" bulk-can="accounting.delete">
    <x-slot:filters>
        <x-form.select name="type" :options="['income' => __('ui.income'), 'expense' => __('ui.expense')]" :value="$type" :placeholder="__('a3.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th>{{ __('ui.description') }}</th>
        <th class="col-num">{{ __('a3.transactions') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($heads as $h)
        <x-ui.tr :loop="$loop" :row="$h">
            <td><div class="ui-cell-title">{{ $h->name }}</div></td>
            <td><x-ui.badge :tone="$h->type === 'income' ? 'success' : 'warning'" :label="$h->type === 'income' ? __('ui.income') : __('ui.expense')" /></td>
            <td>{{ \Illuminate\Support\Str::limit($h->description, 60) ?: '—' }}</td>
            <td class="col-num">{{ $h->transactions_count }}</td>
            <td><x-ui.badge :status="$h->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('accounting.heads.show', $h)" view-can="accounting.view"
                    :edit="route('accounting.heads.edit', $h)" edit-can="accounting.edit"
                    :delete="route('accounting.heads.destroy', $h)" delete-can="accounting.delete"
                    :restore="route('accounting.heads.restore', $h->id)"
                    :force="route('accounting.heads.force', $h->id)"
                    :trashed="$h->trashed()" :name="$h->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
