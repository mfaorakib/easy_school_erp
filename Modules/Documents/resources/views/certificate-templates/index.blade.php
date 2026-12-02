@extends('layouts.admin')
@section('title', __('ui.certificate_templates'))

@section('content')
<x-ui.page-head :title="__('ui.certificate_templates')">
    <x-ui.btn-add :href="route('documents.certificateTemplates.create')" can="documents.templates.create" />
</x-ui.page-head>

<x-ui.table :paginator="$templates" search trash selectable
            :bulk="route('documents.certificateTemplates.bulk')" bulk-can="documents.templates.delete">
    <x-slot:filters>
        <x-form.select name="holder_type" :value="request('holder_type')" :placeholder="__('a9.all_holder_types')"
                       :options="['student' => __('ui.students'), 'staff' => __('ui.staff'), 'general' => __('ui.general')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.heading') }}</th>
        <th>{{ __('ui.holder_type') }}</th>
        <th>{{ __('ui.orientation') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($templates as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div></td>
            <td>{{ $t->heading ?: '—' }}</td>
            <td>
                <x-ui.badge tone="info" :label="match($t->holder_type) { 'student' => __('ui.students'), 'staff' => __('ui.staff'), default => __('ui.general') }" />
            </td>
            <td>{{ $t->orientation === 'landscape' ? __('ui.landscape') : __('ui.portrait') }}</td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" :label="$t->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('documents.certificateTemplates.show', $t)" view-can="documents.templates.view"
                    :edit="route('documents.certificateTemplates.edit', $t)" edit-can="documents.templates.edit"
                    :delete="route('documents.certificateTemplates.destroy', $t)" delete-can="documents.templates.delete"
                    :restore="route('documents.certificateTemplates.restore', $t->id)"
                    :force="route('documents.certificateTemplates.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
