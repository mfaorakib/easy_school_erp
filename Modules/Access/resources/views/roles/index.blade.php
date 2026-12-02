@extends('layouts.admin')
@section('title', __('ui.roles'))

@section('content')
<x-ui.page-head :title="__('ui.roles')">
    <x-ui.btn-add :href="route('access.roles.create')" :label="__('ui.new_role')" can="roles.create" />
</x-ui.page-head>

{{-- No Trash tab and no bulk select for roles: a role is deleted for good, and only a custom one nobody holds. --}}
<x-ui.table :paginator="$roles" search>
    <x-slot:filters>
        <x-form.select name="type" :options="['system' => __('ui.system_role'), 'custom' => __('a11.custom_role')]" :value="request('type')" :placeholder="__('a11.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.role_name') }}</th>
        <th>{{ __('a11.type') }}</th>
        <th class="col-num">{{ __('ui.permissions') }}</th>
        <th class="col-num">{{ __('ui.assigned_users') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($roles as $role)
        @php $isSystem = in_array($role->name, $systemNames, true); @endphp
        <x-ui.tr :loop="$loop" :row="$role">
            <td><div class="ui-cell-title">{{ $role->name }}</div></td>
            <td>
                @if($isSystem)
                    <x-ui.badge tone="info" :label="__('ui.system_role')" />
                @else
                    <x-ui.badge tone="muted" :label="__('a11.custom_role')" />
                @endif
            </td>
            <td class="col-num">{{ $role->permissions_count }}</td>
            <td class="col-num">{{ $role->users_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('access.roles.show', $role)" view-can="roles.view"
                    :edit="route('access.roles.edit', $role)" edit-can="roles.edit"
                    :name="$role->name">
                    {{-- Own delete form: a role is removed permanently, so the kit's "move to the trash" wording would be wrong. --}}
                    @if(! $isSystem && $role->users_count === 0)
                        @can('roles.delete')
                            <form method="POST" action="{{ route('access.roles.destroy', $role) }}"
                                  data-confirm="{{ __('a11.confirm_delete_role', ['name' => $role->name]) }}"
                                  data-confirm-title="{{ __('kit.force_title') }}" data-confirm-ok="{{ __('ui.delete') }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="ui-act is-delete" title="{{ __('ui.delete') }}" aria-label="{{ __('ui.delete') }}"><i class="fa-solid fa-trash" aria-hidden="true"></i><span>{{ __('ui.delete') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
