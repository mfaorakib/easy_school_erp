@extends('layouts.admin')
@section('title', __('ui.id_card_templates'))

@section('content')
<x-ui.page-head :title="__('ui.id_card_templates')">
    <x-ui.btn-add :href="route('documents.idCardTemplates.create')" can="documents.templates.create" />
</x-ui.page-head>

<x-ui.table :paginator="$templates" search trash selectable
            :bulk="route('documents.idCardTemplates.bulk')" bulk-can="documents.templates.delete">
    <x-slot:filters>
        <x-form.select name="holder_type" :value="request('holder_type')" :placeholder="__('a9.all_holder_types')"
                       :options="['student' => __('ui.students'), 'staff' => __('ui.staff')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.holder_type') }}</th>
        <th>{{ __('ui.orientation') }}</th>
        <th>{{ __('ui.background_color') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($templates as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div>@if($t->title)<div class="ui-cell-sub">{{ $t->title }}</div>@endif</td>
            <td><x-ui.badge tone="info" :label="$t->holder_type === 'student' ? __('ui.students') : __('ui.staff')" /></td>
            <td>{{ $t->orientation === 'portrait' ? __('ui.portrait') : __('ui.landscape') }}</td>
            <td><span class="ui-avatar" style="background:{{ preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $t->background_color) ? $t->background_color : '#64748b' }}" title="{{ $t->background_color }}"></span></td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" :label="$t->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('documents.idCardTemplates.show', $t)" view-can="documents.templates.view"
                    :edit="route('documents.idCardTemplates.edit', $t)" edit-can="documents.templates.edit"
                    :delete="route('documents.idCardTemplates.destroy', $t)" delete-can="documents.templates.delete"
                    :restore="route('documents.idCardTemplates.restore', $t->id)"
                    :force="route('documents.idCardTemplates.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
