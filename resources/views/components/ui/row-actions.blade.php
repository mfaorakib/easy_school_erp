{{--
    The View / Edit / Delete / Restore / Force-delete buttons of one table row.
    A button appears only when its URL is given AND the user holds its permission.

        <x-ui.row-actions :view="route('x.show', $m)" view-can="x.view"
                          :edit="route('x.edit', $m)" edit-can="x.edit"
                          :delete="route('x.destroy', $m)" delete-can="x.delete"
                          :restore="route('x.restore', $m->id)" :force="route('x.force', $m->id)"
                          :trashed="$m->trashed()" :name="$m->name" />

    Live row  -> view, edit, delete (soft delete, asks to confirm)
    Trashed   -> restore, force delete (permanent; asks to confirm, stronger wording)
    The default slot adds extra buttons (before the standard ones).
    Restore and force delete follow `delete-can` unless `restore-can` / `force-can` is given.
--}}
@props([
    'view' => null, 'edit' => null, 'delete' => null, 'restore' => null, 'force' => null,
    'viewCan' => null, 'editCan' => null, 'deleteCan' => null, 'restoreCan' => null, 'forceCan' => null,
    'trashed' => false, 'name' => null,
])
@php
    $u = auth()->user();
    $ok = fn ($perm) => ! $perm || ($u && $u->can($perm));
    $label = $name ? '“'.\Illuminate\Support\Str::limit((string) $name, 60).'”' : __('kit.this_record');
@endphp
<div class="ui-actions">
    {{ $slot }}
    @if(! $trashed)
        @if($view && $ok($viewCan))
            <a href="{{ $view }}" class="ui-act is-view" title="{{ __('ui.view') }}" aria-label="{{ __('ui.view') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view') }}</span></a>
        @endif
        @if($edit && $ok($editCan))
            <a href="{{ $edit }}" class="ui-act is-edit" title="{{ __('ui.edit') }}" aria-label="{{ __('ui.edit') }}"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>{{ __('ui.edit') }}</span></a>
        @endif
        @if($delete && $ok($deleteCan))
            <form method="POST" action="{{ $delete }}" data-confirm="{{ __('kit.confirm_delete', ['name' => $label]) }}" data-confirm-ok="{{ __('ui.delete') }}">
                @csrf @method('DELETE')
                <button type="submit" class="ui-act is-delete" title="{{ __('ui.delete') }}" aria-label="{{ __('ui.delete') }}"><i class="fa-solid fa-trash" aria-hidden="true"></i><span>{{ __('ui.delete') }}</span></button>
            </form>
        @endif
    @else
        @if($restore && $ok($restoreCan ?? $deleteCan))
            <form method="POST" action="{{ $restore }}" data-confirm="{{ __('kit.confirm_restore', ['name' => $label]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('kit.restore') }}">
                @csrf
                <button type="submit" class="ui-act is-restore" title="{{ __('kit.restore') }}" aria-label="{{ __('kit.restore') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>{{ __('kit.restore') }}</span></button>
            </form>
        @endif
        @if($force && $ok($forceCan ?? $deleteCan))
            <form method="POST" action="{{ $force }}" data-confirm="{{ __('kit.confirm_force', ['name' => $label]) }}" data-confirm-title="{{ __('kit.force_title') }}" data-confirm-ok="{{ __('kit.force_delete') }}">
                @csrf @method('DELETE')
                <button type="submit" class="ui-act is-force" title="{{ __('kit.force_delete') }}" aria-label="{{ __('kit.force_delete') }}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>{{ __('kit.force_delete') }}</span></button>
            </form>
        @endif
    @endif
</div>
