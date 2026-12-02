@extends('layouts.admin')
@section('title', __('ui.bank_accounts'))

@section('content')
<x-ui.page-head :title="__('ui.bank_accounts')">
    <x-ui.btn-add :href="route('accounting.banks.create')" can="accounting.create" />
</x-ui.page-head>

<p class="ui-head-sub" style="margin-bottom:.75rem">
    {{-- Said plainly, because the two columns answer different questions and a
         reader must not take the balance for a per-session figure. --}}
    <strong>{{ __('ui.balance') }}</strong> {{ __('a3.bank_balance_note') }}
    <strong>{{ __('a3.in') }} / {{ __('a3.out') }}</strong>
    {!! $year ? __('a3.bank_activity_during', ['year' => '<strong>'.e($year->title).'</strong>']) : __('a3.bank_activity_all') !!}
</p>

<x-ui.table :paginator="$accounts" search trash selectable
            :bulk="route('accounting.banks.bulk')" bulk-can="accounting.delete">
    <x-slot:filters>
        <x-form.select name="academic_year_id" :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' — '.__('ui.active') : '')])->all()"
                       :value="$yearId" :placeholder="__('a3.all_sessions')" :label="null" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.bank_name') }}</th>
        <th>{{ __('a3.account_no') }}</th>
        <th>{{ __('a3.type') }}</th>
        <th class="col-num">{{ __('ui.opening_balance') }}</th>
        <th class="col-num">{{ __('a3.in') }}</th>
        <th class="col-num">{{ __('a3.out') }}</th>
        <th class="col-num">{{ __('a3.current_balance') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($accounts as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-title">{{ $a->bank_name }}</div>
                @if($a->account_name)<div class="ui-cell-sub">{{ $a->account_name }}</div>@endif
            </td>
            <td>{{ $a->account_number ?: '—' }}</td>
            <td>{{ $a->account_type ?: '—' }}</td>
            <td class="col-num">{{ number_format($a->opening_balance, 2) }}</td>
            <td class="col-num">{{ number_format($activity[$a->id]['in'], 2) }}</td>
            <td class="col-num">{{ number_format($activity[$a->id]['out'], 2) }}</td>
            <td class="col-num"><x-ui.badge :tone="$balances[$a->id] < 0 ? 'danger' : 'info'" :label="number_format($balances[$a->id], 2)" /></td>
            <td><x-ui.badge :status="$a->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('accounting.banks.show', $a)" view-can="accounting.view"
                    :edit="route('accounting.banks.edit', $a)" edit-can="accounting.edit"
                    :delete="route('accounting.banks.destroy', $a)" delete-can="accounting.delete"
                    :restore="route('accounting.banks.restore', $a->id)"
                    :force="route('accounting.banks.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->label()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
