@extends('layouts.admin')
@section('title', 'Student Promotion')

@section('content')
<div class="page-head"><h1>Student Promotion</h1></div>

{{-- Step 1: pick the current class/section to load its live students --}}
<div class="card">
    <h3 style="margin-top:0">1. Select current class &amp; section</h3>
    <form method="GET" action="{{ route('academic.promotion.create') }}">
        <div class="grid">
            <div><label>From class</label>
                <select name="from_class">
                    <option value="">—</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ $fromClass == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label>From section</label>
                <select name="from_section">
                    <option value="">—</option>
                    @foreach($sections as $s)
                        <option value="{{ $s->id }}" {{ $fromSection == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:flex;align-items:flex-end"><button class="btn">Load Students</button></div>
        </div>
    </form>
</div>

{{-- Step 2: choose target & promote (or graduate terminal-class finishers) --}}
@if($fromClass && $fromSection)
<div class="card">
    <h3 style="margin-top:0">2. Promote to — or Graduate</h3>
    @if($students->isEmpty())
        <div class="empty">No live students found in this class/section.</div>
    @else
    {{-- One checkbox table feeds the promote form directly (name="student_ids[]").
         "Graduate Selected" copies the same checked ids into a second, hidden
         form just before submitting it — a student either moves to a next
         class or leaves the roll entirely (graduate), never both at once. --}}
    <form method="POST" action="{{ route('academic.promotion.store') }}" id="promoteForm">
        @csrf
        <div class="grid">
            <div><label>To year *</label>
                <select name="to_year_id" required>
                    @foreach($years as $y)
                        <option value="{{ $y->id }}">{{ $y->title }} {{ $y->is_active ? '(current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div><label>To class *</label>
                <select name="to_class_id" required>
                    @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div><label>To section *</label>
                <select name="to_section_id" required>
                    @foreach($sections as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
        <table style="margin-top:1rem">
            <thead><tr>
                <th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)"></th>
                <th>Adm #</th><th>Name</th><th>This year's result</th>
            </tr></thead>
            <tbody>
            @foreach($students as $student)
                <tr>
                    <td><input class="pick" type="checkbox" name="student_ids[]" value="{{ $student->id }}" checked style="width:auto"></td>
                    <td>{{ $student->admission_no }}</td>
                    <td>{{ $student->full_name }}</td>
                    <td>
                        @if(in_array($student->id, $failedIds, true))
                            <span class="badge" style="color:var(--danger)" title="Failed at least one exam this session">Failed</span>
                        @else
                            <span class="badge badge-muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>

        <div style="margin-top:1.25rem;display:flex;gap:.5rem">
            <button class="btn">Promote Selected</button>
            <button type="button" class="btn btn-ghost" onclick="submitGraduate()">Graduate Selected</button>
        </div>
    </form>

    <form method="POST" action="{{ route('academic.promotion.graduate') }}" id="graduateForm" style="display:none">
        @csrf
    </form>

    <script>
        function submitGraduate() {
            var checked = document.querySelectorAll('#promoteForm .pick:checked');
            if (! checked.length) { alert('Select at least one student.'); return; }
            if (! confirm('Graduate ' + checked.length + ' selected student(s)? They leave the roll with no further class enrollment — use this for a terminal class (e.g. Class 10 / SSC finishers), not students moving up a class.')) { return; }
            var form = document.getElementById('graduateForm');
            form.querySelectorAll('input[name="student_ids[]"]').forEach(function (el) { el.remove(); });
            checked.forEach(function (cb) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'student_ids[]';
                hidden.value = cb.value;
                form.appendChild(hidden);
            });
            form.submit();
        }
    </script>
    @endif
</div>
@endif
@endsection
