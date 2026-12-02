@extends('layouts.admin')
@section('title', __('ui.transfer'))

@section('content')
<x-ui.page-head :title="__('a3.transfer_name', ['id' => $transfer->id, 'amount' => number_format((float) $transfer->amount, 2)])" :subtitle="__('ui.transfers')" :back="route('accounting.transfers.index')">
    @can('accounting.edit')
        <a href="{{ route('accounting.transfers.edit', $transfer) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a3.date') => $transfer->transfer_date?->format('d M Y'),
    __('ui.from_account') => $transfer->fromAccount?->label(),
    __('ui.to_account') => $transfer->toAccount?->label(),
    __('ui.amount') => number_format($transfer->amount, 2),
    __('ui.purpose') => $transfer->purpose,
]" />
@endsection
