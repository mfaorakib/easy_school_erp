<?php

namespace Modules\Admission\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Rules\RealisticBirthDate;
use Modules\Admission\Models\AdmissionApplication;
use Modules\Admission\Models\AdmissionApplicationDocument;
use Modules\Foundation\Models\BaseGroup;
use Modules\Foundation\Support\GuardsRestore;

class AdminApplicationController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    /*
     * There is no admission.edit / admission.delete permission: reviewing an application
     * (fixing a typo, confirming) rides on admission.confirm, and removing one (the same
     * decision as rejecting it) on admission.reject.
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:admission.view', only: ['index', 'show', 'print', 'file']),
            new Middleware('permission:admission.confirm', only: ['edit', 'update']),
            new Middleware('permission:admission.reject', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return AdmissionApplication::class;
    }

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'confirmed', 'rejected'], true) ? $request->query('status') : null;

        $applications = $this->scopeTrash(AdmissionApplication::with('desiredClass'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['reference_no', 'first_name', 'last_name', 'guardian_name', 'guardian_mobile']))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('admission::applications.index', compact('applications', 'status'));
    }

    public function show(AdmissionApplication $application)
    {
        $application->load(['desiredClass', 'desiredSection', 'gender', 'religion', 'bloodGroup', 'reviewer', 'student']);
        $documents = $application->documents()->with('type')->paginate(10, ['*'], 'doc_page')->withQueryString();
        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();

        return view('admission::applications.show', compact('application', 'documents', 'classes', 'sections'));
    }

    public function edit(AdmissionApplication $application)
    {
        if ($application->status !== AdmissionApplication::STATUS_PENDING) {
            return redirect()->route('admission.admin.applications.show', $application)->with('error', __('a1.application_locked'));
        }

        return view('admission::applications.form', $this->formData() + ['application' => $application]);
    }

    public function update(Request $request, AdmissionApplication $application)
    {
        if ($application->status !== AdmissionApplication::STATUS_PENDING) {
            return redirect()->route('admission.admin.applications.show', $application)->with('error', __('a1.application_locked'));
        }

        $application->update($request->validate([
            'first_name' => ['required', 'string', 'max:70'],
            'last_name' => ['nullable', 'string', 'max:70'],
            'gender_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'religion_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'blood_group_id' => ['nullable', 'integer', 'exists:base_setups,id'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today', new RealisticBirthDate],
            'birth_registration_no' => ['nullable', 'string', 'max:30'],
            'desired_class_id' => ['required', 'integer', 'exists:classes,id'],
            'desired_section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_relation' => ['nullable', 'string', 'max:50'],
            'guardian_mobile' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'guardian_email' => ['nullable', 'email', 'max:120'],
            'present_address' => ['nullable', 'string', 'max:500'],
            'previous_school' => ['nullable', 'string', 'max:150'],
        ]));

        return redirect()->route('admission.admin.applications.show', $application)->with('status', __('a1.application_updated'));
    }

    /**
     * The only way to open an uploaded document (QA item D-1): the files sit on the private
     * disk, so /storage/admission/documents/... is not reachable. Same rule as the detail page.
     */
    public function file(AdmissionApplication $application, AdmissionApplicationDocument $document)
    {
        abort_unless((int) $document->admission_application_id === (int) $application->id, 404);

        return PrivateFile::response($document->file_path, $document->downloadName());
    }

    public function destroy(AdmissionApplication $application)
    {
        $application->delete();

        return redirect()->route('admission.admin.applications.index')
            ->with('status', __('kit.trashed', ['name' => $application->fullName()]));
    }

    protected function trashName(Model $model): string
    {
        return $model->fullName().' (#'.$model->reference_no.')';
    }

    /** Remove the uploaded files with a rejected/pending application - never a confirmed one, whose files now belong to the student. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->status === AdmissionApplication::STATUS_CONFIRMED) {
            return;
        }

        foreach ($model->documents()->withTrashed()->get() as $document) {
            PrivateFile::delete($document->file_path);
        }

        if ($model->photo_path) {
            Storage::disk('public')->delete($model->photo_path);
        }
    }

    public function print(AdmissionApplication $application)
    {
        abort_unless($application->status === AdmissionApplication::STATUS_CONFIRMED, 404);

        $application->load(['gender', 'reviewer', 'student.liveRecord.schoolClass', 'student.liveRecord.section']);
        $record = optional($application->student?->liveRecord)->first();

        return view('admission::print.confirmation', compact('application', 'record'));
    }

    private function formData(): array
    {
        $options = fn (string $slug) => ($g = BaseGroup::where('slug', $slug)->first())
            ? $g->setups()->where('is_active', true)->orderBy('position')->pluck('name', 'id')->all()
            : [];

        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id')->all(),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id')->all(),
            'genders' => $options('gender'),
            'religions' => $options('religion'),
            'bloodGroups' => $options('blood_group'),
        ];
    }
}
