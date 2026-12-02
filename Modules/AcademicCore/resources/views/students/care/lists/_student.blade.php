{{-- The student cell of a care list row: avatar, name (links to the student's care file), admission no. --}}
<div class="ui-cell-main">
    <span class="ui-avatar">{{ mb_strtoupper(mb_substr((string) $s?->full_name, 0, 1)) }}</span>
    <div>
        <div class="ui-cell-title">
            @if($s && ! $s->trashed())<a href="{{ route('academic.students.care.index', $s) }}">{{ $s->full_name }}</a>@else{{ $s?->full_name ?? '—' }}@endif
        </div>
        <div class="ui-cell-sub">{{ $s?->admission_no }}</div>
    </div>
</div>
