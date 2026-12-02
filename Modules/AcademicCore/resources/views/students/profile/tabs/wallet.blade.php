@if(empty($d['wallet']))
    <div class="card"><x-ui.empty :text="__('p5.no_wallet')" icon="fa-wallet" /></div>
@else
<div class="card">
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ number_format((float) $d['wallet']->balance, 2) }}</div><div class="l">{{ __('p5.wallet_balance') }}</div></div>
        <div class="stat"><div class="n"><x-ui.badge :status="$d['wallet']->is_active ? 'active' : 'inactive'" :label="$d['wallet']->is_active ? __('ui.active') : __('ui.inactive')" /></div><div class="l">{{ __('ui.status') }}</div></div>
    </div>
</div>

<x-ui.table :paginator="$d['transactions']" :title="__('p5.wallet_transactions')" :per-page="false" :empty="__('p5.no_wallet_tx')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p5.type') }}</th><th class="col-num">{{ __('ui.amount') }}</th><th class="col-num">{{ __('p5.balance_after') }}</th><th>{{ __('ui.notes') }}</th>
    </x-slot:head>
    @foreach($d['transactions'] as $t)
        <x-ui.tr :loop="$loop">
            <td>{{ $t->transacted_on?->format('d M Y') }}</td>
            <td><x-ui.badge :tone="$t->isCredit() ? 'success' : 'danger'" :label="$t->isCredit() ? __('p5.credit') : __('p5.debit')" /></td>
            <td class="col-num">{{ $t->isCredit() ? '+' : '−' }}{{ number_format((float) $t->amount, 2) }}</td>
            <td class="col-num">{{ number_format((float) $t->balance_after, 2) }}</td>
            <td>{{ $t->note ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
