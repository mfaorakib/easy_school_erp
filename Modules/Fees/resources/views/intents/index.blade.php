@extends('layouts.admin')
@section('title', __('ui.confirm_payment'))

@section('content')
<x-ui.page-head :title="__('ui.confirm_payment')" :subtitle="__('a4.intents_hint')" />

<x-ui.table :paginator="$intents" search trash selectable
            :bulk="route('fees.intents.bulk')" bulk-can="fees.intents.confirm">
    <x-slot:filters>
        <x-form.select name="status" :value="$status" :blank="false"
                       :options="['pending' => __('a4.st_pending'), 'completed' => __('a4.st_completed'), 'failed' => __('a4.st_failed'), 'all' => __('ui.all')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a4.fee') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a4.pay_method') }}</th>
        <th>{{ __('ui.transaction_reference') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($intents as $i)
        <x-ui.tr :loop="$loop" :row="$i">
            <td><div class="ui-cell-title">{{ $i->assignment?->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $i->created_at->format('d M Y, h:i A') }}</div></td>
            <td>{{ $i->assignment?->master?->type?->name ?? '—' }}</td>
            <td class="col-num">{{ number_format($i->amount, 2) }}</td>
            <td>{{ $i->method?->name ?? '—' }}@if($i->method)<div class="ui-cell-sub">{{ $i->method->driver }}</div>@endif</td>
            <td>{{ $i->gateway_reference ?: '—' }}</td>
            <td><x-ui.badge :status="$i->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.intents.show', $i)" view-can="fees.view"
                    :delete="route('fees.intents.destroy', $i)" delete-can="fees.intents.confirm"
                    :restore="route('fees.intents.restore', $i->id)"
                    :force="route('fees.intents.force', $i->id)"
                    :trashed="$i->trashed()" :name="'#'.$i->id">
                    @if($i->isPending() && ! $i->trashed())
                        @can('fees.intents.confirm')
                            <form method="POST" action="{{ route('fees.intents.confirm', $i) }}"
                                  data-confirm="{{ __('a4.intent_confirm_q', ['amount' => number_format($i->amount, 2)]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.confirm_payment') }}">
                                @csrf
                                <button type="submit" class="ui-act is-restore" title="{{ __('ui.confirm_payment') }}" aria-label="{{ __('ui.confirm_payment') }}"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ __('ui.confirm_payment') }}</span></button>
                            </form>
                            <a href="{{ route('fees.intents.show', $i) }}#reject" class="ui-act is-extra" title="{{ __('ui.reject') }}"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>{{ __('ui.reject') }}</span></a>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
