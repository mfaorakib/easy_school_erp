<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use App\Core\Rules\PhoneNumber;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentHealthProfile;
use Modules\AcademicCore\Support\CareAccess;

/**
 * The one health profile of a student (blood group, allergies, conditions, medication, doctor, insurance).
 * One row per student: saving creates it, or updates / brings back the existing one.
 */
class HealthProfileController extends Controller implements HasMiddleware
{
    use ReturnsToCaller;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:studentcare.view', only: ['edit']),
            new Middleware('permission:studentcare.health', only: ['edit', 'update', 'destroy']),
            new Middleware('permission:studentcare.delete', only: ['destroy']),
        ];
    }

    public function edit(Request $request, Student $student)
    {
        $profile = StudentHealthProfile::where('student_id', $student->id)->first() ?? new StudentHealthProfile(['student_id' => $student->id]);

        abort_unless(CareAccess::can($profile->exists ? 'edit' : 'create', 'health'), 403);

        return view('academiccore::students.care.form', [
            'student' => $student,
            'record' => $profile,
            'key' => 'health',
            'title' => __('ui.edit').' — '.__('p9.title_health'),
            'action' => route('academic.students.care.health.update', $student),
            'method' => 'PUT',
            'back' => $this->returnTo($request, $student),
            'fields' => 'academiccore::students.care.fields.health',
            'files' => false,
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        // A trashed profile is brought back by saving: there is only ever one row per student.
        $profile = StudentHealthProfile::withTrashed()->where('student_id', $student->id)->first();

        abort_unless(CareAccess::can($profile && ! $profile->trashed() ? 'edit' : 'create', 'health'), 403);

        $request->merge(['doctor_phone' => is_string($request->input('doctor_phone')) ? preg_replace('/[\s\-().]/', '', $request->input('doctor_phone')) : null]);

        $data = $request->validate([
            'blood_group' => ['nullable', 'in:'.implode(',', StudentHealthProfile::BLOOD_GROUPS)],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'chronic_conditions' => ['nullable', 'string', 'max:2000'],
            'current_medications' => ['nullable', 'string', 'max:2000'],
            'disabilities' => ['nullable', 'string', 'max:2000'],
            'doctor_name' => ['nullable', 'string', 'max:120'],
            'doctor_phone' => ['nullable', 'string', 'max:20', new PhoneNumber],
            'insurance_provider' => ['nullable', 'string', 'max:120'],
            'insurance_policy_no' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], collect(['blood_group', 'allergies', 'chronic_conditions', 'current_medications', 'disabilities', 'doctor_name', 'doctor_phone', 'insurance_provider', 'insurance_policy_no', 'notes'])
            ->mapWithKeys(fn ($f) => [$f => __('p9.f_'.$f)])->all());

        if ($profile) {
            if ($profile->trashed()) {
                $profile->restore();
            }
            $profile->fill($data)->save();
            $profile->logQuietUpdate();
        } else {
            $profile = StudentHealthProfile::create($data + ['student_id' => $student->id, 'recorded_by' => $request->user()?->id]);
        }

        return redirect()->to($this->returnTo($request, $student))->with('status', __('p9.saved', ['name' => __('p9.health_profile')]));
    }

    /** Clear the health profile (soft delete; saving the profile again brings it back). */
    public function destroy(Request $request, Student $student): RedirectResponse
    {
        StudentHealthProfile::where('student_id', $student->id)->get()->each->delete();

        return redirect()->to($this->returnTo($request, $student))->with('status', __('kit.trashed', ['name' => __('p9.health_profile')]));
    }
}
