@extends('layouts.admin')
@section('title', __('ui.postal'))

@section('content')
<x-ui.page-head :title="($record->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.postal')" :back="route('frontoffice.postal.index', ['type' => $record->type ?: 'dispatch'])" />

<x-form :action="$record->exists ? route('frontoffice.postal.update', $record) : route('frontoffice.postal.store')"
        :method="$record->exists ? 'PUT' : 'POST'" :model="$record" :cancel="route('frontoffice.postal.index', ['type' => $record->type ?: 'dispatch'])" :files="true">
    <x-form.radio name="type" :label="__('ui.type')" required col="6"
                  :options="['dispatch' => __('ui.dispatch'), 'receive' => __('ui.receive')]" />
    <x-form.input name="postal_date" :label="__('ui.date')" type="date" required min="1990-01-02" max="{{ now()->toDateString() }}" col="6" />
    <x-form.input name="title" :label="__('a8.title')" required maxlength="255" col="6" />
    <x-form.input name="party" :label="__('a8.to_from')" maxlength="255" col="6" />
    <x-form.input name="reference_no" :label="__('a8.reference_no')" maxlength="255" col="6" />
    <x-form.input name="address" :label="__('ui.address')" maxlength="255" col="6" />
    <x-form.textarea name="note" :label="__('a8.note')" maxlength="5000" />
    <x-form.file name="attachment" :label="__('a8.attachment')" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx"
                 :current="$record->attachmentUrl()" :hint="__('a8.attachment_hint')" />
</x-form>
@endsection
