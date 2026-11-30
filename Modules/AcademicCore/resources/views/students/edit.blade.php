@extends('layouts.admin')
@section('title', 'Edit Student')

@section('content')
<div class="page-head"><h1>Edit — {{ $student->full_name }}</h1>
    <a href="{{ route('academic.students.show', $student) }}" class="btn btn-ghost">Back</a></div>

<form method="POST" action="{{ route('academic.students.update', $student) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <div class="card">
        <h3 style="margin-top:0">Student</h3>
        <p class="l" style="color:var(--muted);font-size:.82rem;margin-top:0">Class, section, roll and admission number are changed via Promotion, not here.</p>
        <div class="grid">
            <div><label>First name *</label><input name="first_name" value="{{ old('first_name', $student->first_name) }}" required></div>
            <div><label>Last name</label><input name="last_name" value="{{ old('last_name', $student->last_name) }}"></div>
            <div><label>Gender</label>
                <select name="gender_id">
                    <option value="">—</option>
                    @foreach($genders as $g)
                        <option value="{{ $g->id }}" {{ old('gender_id', $student->gender_id) == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label>Date of birth</label><input name="date_of_birth" type="date" value="{{ old('date_of_birth', optional($student->date_of_birth)->format('Y-m-d')) }}"></div>
            <div><label>Email</label><input name="email" type="email" value="{{ old('email', $student->email) }}"></div>
            <div><label>Mobile</label><input name="mobile" value="{{ old('mobile', $student->mobile) }}"></div>
            <div><label>Photo</label>
                @if($student->photo)
                    <div style="margin-bottom:.4rem">
                        <img src="{{ \Modules\Documents\Services\DocumentService::media($student->photo) }}" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover">
                    </div>
                @endif
                <input name="photo" type="file" accept="image/*">
            </div>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top:0">Category / Group</h3>
        <div class="grid">
            <div><label>Category</label>
                <select name="student_category_id">
                    <option value="">—</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ old('student_category_id', $student->student_category_id) == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label>Group</label>
                <select name="student_group_id">
                    <option value="">—</option>
                    @foreach($groups as $grp)
                        <option value="{{ $grp->id }}" {{ old('student_group_id', $student->student_group_id) == $grp->id ? 'selected' : '' }}>{{ $grp->name }}</option>
                    @endforeach
                </select>
            </div>
            @php($liveRecord = $student->liveRecord()->first())
            <div><label>Roll #</label>
                <input name="roll_no" type="number" min="1"
                       value="{{ old('roll_no', optional($liveRecord)->roll_no) }}"
                       @disabled(! $liveRecord)>
                @error('roll_no')<small class="badge btn-danger">{{ $message }}</small>@enderror
                @if(! $liveRecord)
                    <small style="color:var(--muted)">No live enrolment — roll is set when the student is enrolled.</small>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top:0">Guardian</h3>
        <p class="l" style="color:var(--muted);font-size:.82rem;margin-top:0">Editing here also updates any siblings sharing the same guardian.</p>
        <div class="grid">
            <div><label>Guardian name</label><input name="guardian_name" value="{{ old('guardian_name', optional($student->guardian)->guardian_name) }}"></div>
            <div><label>Guardian mobile</label><input name="guardian_mobile" value="{{ old('guardian_mobile', optional($student->guardian)->guardian_mobile) }}"></div>
            <div><label>Guardian email</label><input name="guardian_email" type="email" value="{{ old('guardian_email', optional($student->guardian)->guardian_email) }}"></div>
            <div><label>Relation</label><input name="guardian_relation" value="{{ old('guardian_relation', optional($student->guardian)->guardian_relation) }}"></div>
            <div><label>Father's name</label><input name="father_name" maxlength="120" value="{{ old('father_name', optional($student->guardian)->father_name) }}"></div>
            <div><label>Mother's name</label><input name="mother_name" maxlength="120" value="{{ old('mother_name', optional($student->guardian)->mother_name) }}"></div>
        </div>
    </div>

    <button class="btn">Save Changes</button>
</form>
@endsection
