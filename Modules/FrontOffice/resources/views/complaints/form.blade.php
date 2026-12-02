@extends('layouts.admin')
@section('title', __('ui.complaints'))

@section('content')
<x-ui.page-head :title="($complaint->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.complaints')" :back="route('frontoffice.complaints.index')" />

<x-form :action="$complaint->exists ? route('frontoffice.complaints.update', $complaint) : route('frontoffice.complaints.store')"
        :method="$complaint->exists ? 'PUT' : 'POST'" :model="$complaint" :cancel="route('frontoffice.complaints.index')" :files="true">
    <x-form.input name="complainant_name" :label="__('a8.complainant')" required maxlength="255" col="6" />
    <x-form.input name="phone" :label="__('ui.mobile')" type="tel" maxlength="40" col="6" />
    <x-form.select name="complaint_type_id" :label="__('ui.type')" :options="$types" col="6" />
    <x-form.input name="source" :label="__('ui.source')" maxlength="255" col="6" />
    <x-form.input name="complaint_date" :label="__('ui.date')" type="date" required min="1990-01-02" max="{{ now()->toDateString() }}" col="4" />
    <x-form.select name="assigned_to" :label="__('ui.assigned_to')" :options="$staff" col="4" />
    <x-form.radio name="status" :label="__('ui.status')" required col="4"
                  :options="['open' => __('ui.open'), 'in_progress' => __('ui.in_progress'), 'resolved' => __('ui.resolved')]" />
    <x-form.textarea name="description" :label="__('ui.description')" maxlength="5000" />
    <x-form.textarea name="action_taken" :label="__('ui.action_taken')" maxlength="5000" />
    <x-form.file name="attachment" :label="__('a8.attachment')" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx"
                 :current="$complaint->attachmentUrl()" :hint="__('a8.attachment_hint')" />
</x-form>
@endsection
