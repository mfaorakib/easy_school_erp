{{-- A titled block inside <x-form>: <x-form.section title="Guardian details" description="…" /> --}}
@props(['title', 'description' => null])
<div class="es-form-section">
    <h3>{{ $title }}</h3>
    @if($description)<p>{{ $description }}</p>@endif
</div>
