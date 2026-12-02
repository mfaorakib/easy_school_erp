@extends('layouts.admin')
@section('title', __('ui.stipend_awards'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.($award->student?->full_name ?? '—')" :subtitle="$award->program?->name" :back="route('fees.stipends.awards.show', $award)" />

<x-form :action="route('fees.stipends.awards.update', $award)" method="PUT" :model="$award" :cancel="route('fees.stipends.awards.show', $award)">
    <x-form.input name="amount" type="number" :label="__('ui.stipend_instalment')" step="0.01" min="0" max="9999999.99"
                  :hint="__('a4.award_amount_hint')" col="6" />
    <x-form.radio name="status" :label="__('ui.status')" required col="6"
                  :options="['active' => __('ui.active'), 'suspended' => __('a4.st_suspended'), 'ended' => __('a4.st_ended')]" />
    <x-form.input name="payee_name" :label="__('ui.stipend_payee')" maxlength="150" col="4" />
    <x-form.input name="payee_account" :label="__('a4.payee_account')" maxlength="60" col="4" />
    <x-form.select name="payee_method" :label="__('a4.payee_method')" :options="$methods" :placeholder="'—'" col="4" />
    <x-form.textarea name="note" :label="__('a4.note')" maxlength="500" />
</x-form>
@endsection
