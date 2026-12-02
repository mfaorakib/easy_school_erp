@extends('layouts.admin')
@section('title', __('ui.student_fines'))

@section('content')
<x-ui.page-head :title="__('ui.student_fines')" :subtitle="__('a4.fines_hint')" />

@can('fees.fines.manage')
<details class="card" @if($errors->any()) open @endif>
    <summary style="cursor:pointer;font-weight:700"><i class="fa-solid fa-plus" aria-hidden="true"></i> {{ __('a4.impose_fine') }}</summary>
    <div style="margin-top:1rem">
        <x-form :card="false" :action="route('fees.fines.store')" :submit="__('a4.impose_fine')">
            <x-form.field name="student_id" :label="__('ui.student')" required col="6">
                <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ old('student_id') }}"
                     data-picker-placeholder="{{ __('a4.student_picker_ph') }}"></div>
            </x-form.field>
            <x-form.input name="reason" :label="__('ui.reason')" required maxlength="191" col="6" />
            <x-form.input name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="0.01" max="9999999.99" col="4" />
            <x-form.input name="fine_date" type="date" :label="__('a4.fine_date')" :value="now()->toDateString()"
                          :min="now()->subYears(3)->toDateString()" :max="now()->toDateString()" col="4" />
            <x-form.input name="reference_name" :label="__('p12.reference_name')" maxlength="150"
                          :hint="__('p12.reference_hint')" col="4" />
        </x-form>
    </div>
</details>
@endcan

<x-ui.table :paginator="$fines" :search="__('a4.fines_search_ph')" trash selectable
            :bulk="route('fees.fines.bulk')" bulk-can="fees.fines.manage">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('ui.sections').': '.__('ui.all')" />
        <x-form.select name="status" :value="request('status')" :placeholder="__('ui.status').': '.__('ui.all')"
                       :options="['pending' => __('a4.st_pending'), 'collected' => __('a4.st_collected'), 'waived' => __('a4.st_waived')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.reason') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($fines as $fine)
        @php($st = $fine->status())
        {{-- Deleting / restoring a COLLECTED fine moves its income in or out of the books: that needs fees.collect as well. --}}
        @php($canVoid = ! $fine->is_collected || auth()->user()?->can('fees.collect'))
        <x-ui.tr :loop="$loop" :row="$fine">
            <td><div class="ui-cell-title">{{ $fine->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $fine->studentLabel() }}</div></td>
            <td>
                {{ $fine->reason }}
                @if($fine->reference_name)<div class="ui-cell-sub">{{ __('p12.reference_short') }}: {{ $fine->reference_name }}</div>@endif
                @if($st === 'waived' && $fine->waive_reason)<div class="ui-cell-sub">{{ __('a4.waive_reason') }}: {{ $fine->waive_reason }}@if($fine->waive_reference_name) · {{ __('p12.reference_short') }}: {{ $fine->waive_reference_name }}@endif</div>@endif
            </td>
            <td class="col-num">{{ number_format($fine->amount, 2) }}</td>
            <td>{{ $fine->fine_date?->format('d M Y') }}</td>
            <td><x-ui.badge :tone="['collected' => 'success', 'waived' => 'muted', 'pending' => 'warning'][$st]" :label="__('a4.st_'.$st)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.fines.show', $fine)" view-can="fees.view"
                    :edit="$st === 'pending' ? route('fees.fines.edit', $fine) : null" edit-can="fees.fines.manage"
                    :delete="$canVoid ? route('fees.fines.destroy', $fine) : null" delete-can="fees.fines.manage"
                    :restore="$canVoid ? route('fees.fines.restore', $fine->id) : null"
                    :force="$canVoid ? route('fees.fines.force', $fine->id) : null"
                    :trashed="$fine->trashed()" :name="$fine->receipt_no">
                    @if(! $fine->trashed())
                        @if($st === 'collected')
                            <a href="{{ route('fees.fines.receipt', $fine) }}" class="ui-act is-extra" title="{{ __('ui.receipt') }}"><i class="fa-solid fa-receipt" aria-hidden="true"></i><span>{{ __('ui.receipt') }}</span></a>
                        @elseif($st === 'pending')
                            @can('fees.collect')
                                <form method="POST" action="{{ route('fees.fines.collect', $fine) }}" data-confirm="{{ __('a4.fine_collect_q', ['amount' => number_format($fine->amount, 2)]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.collect') }}">
                                    @csrf
                                    <button type="submit" class="ui-act is-restore" title="{{ __('ui.collect') }}" aria-label="{{ __('ui.collect') }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i><span>{{ __('ui.collect') }}</span></button>
                                </form>
                            @endcan
                            @can('fees.fines.manage')
                                <a href="{{ route('fees.fines.show', $fine) }}#waive" class="ui-act is-extra" title="{{ __('a4.waive') }}"><i class="fa-solid fa-hand-holding-heart" aria-hidden="true"></i><span>{{ __('a4.waive') }}</span></a>
                            @endcan
                        @endif
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
