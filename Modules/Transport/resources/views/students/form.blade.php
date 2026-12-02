@extends('layouts.admin')
@section('title', __('ui.student_transport'))

@section('content')
<x-ui.page-head :title="($assignment->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.student_transport')" :back="route('transport.students.index')" />

@if(! $assignment->exists && ! $hasStudents)
    <div class="card"><x-ui.empty :text="__('a8.no_active_students_yet')" /></div>
@elseif($routes->isEmpty())
    <div class="card"><x-ui.empty :text="__('a8.no_active_routes_yet')" /></div>
@else
    @php($routeId = old('transport_route_id', $assignment->transport_route_id))
    @php($oldStudent = old('student_id') ? \Modules\AcademicCore\Models\Student::find(old('student_id')) : null)
    <x-form :action="$assignment->exists ? route('transport.students.update', $assignment) : route('transport.students.store')"
            :method="$assignment->exists ? 'PUT' : 'POST'" :model="$assignment" :cancel="route('transport.students.index')" :submit="__('ui.assign')">
        @if($assignment->exists)
            <x-form.input name="student_name" :label="__('ui.student')" :value="$assignment->student?->full_name" readonly col="6" />
        @else
            <x-form.field name="student_id" :label="__('ui.student')" required col="6">
                <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ old('student_id') }}" data-picker-label="{{ $oldStudent?->full_name }}"
                     data-picker-placeholder="{{ __('a8.search_student_ph') }}"></div>
            </x-form.field>
        @endif
        <x-form.select name="transport_route_id" id="tt-route" :label="__('a8.route')" required col="6" :placeholder="__('a8.select_route')">
            <option value="">{{ __('a8.select_route') }}</option>
            @foreach($routes as $r)
                <option value="{{ $r->id }}" @selected((string) $routeId === (string) $r->id)>{{ $r->name }} — {{ number_format($r->fare, 2) }}</option>
            @endforeach
        </x-form.select>
        <x-form.select name="vehicle_id" id="tt-vehicle" :label="__('a8.vehicle')" col="6" :hint="__('a8.vehicle_follows_route')">
            <option value="">—</option>
            @foreach($vehicles as $v)
                <option value="{{ $v->id }}" data-routes="{{ $v->routes->pluck('id')->implode(',') }}" @selected((string) old('vehicle_id', $assignment->vehicle_id) === (string) $v->id)>{{ $v->vehicle_no }}@if($v->driver_name) — {{ $v->driver_name }}@endif</option>
            @endforeach
        </x-form.select>
    </x-form>

    {{-- The vehicle list follows the chosen route: only vehicles that serve it are offered (QA M-10). --}}
    <script>
    (function () {
        var route = document.getElementById('tt-route'), veh = document.getElementById('tt-vehicle');
        if (!route || !veh || veh.dataset.byRoute) return;
        veh.dataset.byRoute = '1';
        var all = Array.prototype.map.call(veh.options, function (o) { return { v: o.value, t: o.textContent, r: o.dataset.routes || '' }; });
        function apply() {
            var rid = String(route.value || ''), keep = veh.value;
            veh.innerHTML = '';
            all.forEach(function (o) {
                if (o.v !== '' && (rid === '' || o.r.split(',').indexOf(rid) === -1)) return;
                var op = new Option(o.t, o.v, false, o.v === keep);
                op.dataset.routes = o.r;
                veh.add(op);
            });
        }
        route.addEventListener('change', apply);
        apply();
    })();
    </script>
@endif
@endsection
