@extends('layouts.admin')
@section('title', __('ui.permission_matrix').' — '.$role->name)

@section('content')
<x-ui.page-head :title="__('ui.permission_matrix').' — '.$role->name"
                :subtitle="$isSystem ? __('ui.system_role_note') : null"
                :back="route('access.roles.index')" />

{{-- One search box and one select-all for the whole matrix (each group also has its own). --}}
<div class="card" id="permTools" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
    <input type="search" id="permFilter" placeholder="{{ __('a11.filter_permissions') }}" aria-label="{{ __('a11.filter_permissions') }}" style="flex:1 1 220px;max-width:340px;margin:0" autocomplete="off">
    <button type="button" class="btn btn-sm btn-ghost" id="permAll">{{ __('ui.select_all') }}</button>
    <button type="button" class="btn btn-sm btn-ghost" id="permNone">{{ __('ui.clear_all') }}</button>
    <span class="ui-cell-sub" id="permCount"></span>
</div>

<x-form :action="route('access.roles.update', $role)" method="PUT" :cancel="route('access.roles.index')" :grid="false" id="permForm">
    @foreach($groups as $groupLabel => $options)
        <div class="es-form-grid" data-perm-group>
            <x-form.section :title="$groupLabel" />
            <x-form.checkbox-group name="permissions[]" :options="$options" :value="$current" cols="2" :filter="false" />
        </div>
    @endforeach
</x-form>

<script>
    (function () {
        var form = document.getElementById('permForm');
        var filter = document.getElementById('permFilter');
        if (!form || !filter) return;
        function boxes() { return form.querySelectorAll('input[name="permissions[]"]'); }
        function count() {
            var all = boxes(), on = 0;
            all.forEach(function (c) { if (c.checked) on++; });
            document.getElementById('permCount').textContent = on + ' / ' + all.length;
        }
        filter.addEventListener('input', function () {
            var q = filter.value.trim().toLowerCase();
            form.querySelectorAll('[data-perm-group]').forEach(function (g) {
                var any = false;
                g.querySelectorAll('[data-cb-item]').forEach(function (it) {
                    var hit = q === '' || it.getAttribute('data-cb-item').indexOf(q) !== -1;
                    it.hidden = !hit;
                    if (hit) any = true;
                });
                g.hidden = !any;
            });
        });
        document.getElementById('permAll').addEventListener('click', function () {
            boxes().forEach(function (c) { if (!c.closest('[hidden]')) c.checked = true; });
            count();
        });
        document.getElementById('permNone').addEventListener('click', function () {
            boxes().forEach(function (c) { if (!c.closest('[hidden]')) c.checked = false; });
            count();
        });
        form.addEventListener('change', count);
        count();
    })();
</script>
@endsection
