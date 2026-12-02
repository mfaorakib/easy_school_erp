<?php

namespace Modules\AcademicCore\Http\Controllers\Care;

use App\Core\Rules\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Validator;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentContact;

/** Emergency contacts and the people allowed to collect a student. */
class ContactController extends CareController
{
    public const SAFETY = true;

    public static function middleware(): array
    {
        return array_merge(parent::middleware(), [
            new Middleware('permission:studentcare.create', only: ['fromGuardian']),
            new Middleware('permission:studentcare.health', only: ['fromGuardian']),
        ]);
    }

    protected function model(): string
    {
        return StudentContact::class;
    }

    protected function key(): string
    {
        return 'contacts';
    }

    protected function dateColumn(): string
    {
        return 'created_at';
    }

    protected function searchColumns(): array
    {
        return ['name', 'relation', 'phone', 'alt_phone', 'id_no', 'student.full_name', 'student.admission_no'];
    }

    /** Grouped by student, "call first" at the top. */
    protected function ordered(Builder $query): Builder
    {
        return $query->orderBy('student_contacts.student_id')->orderBy('student_contacts.priority')->orderBy('student_contacts.id');
    }

    protected function defaults(Student $student): array
    {
        return ['is_emergency' => true, 'can_pickup' => false, 'priority' => $this->care()->nextPriority($student)];
    }

    protected function formData(Student $student, Model $record): array
    {
        return ['files' => true];
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $query->when($request->boolean('pickup'), fn ($q) => $q->where('can_pickup', true))
            ->when($request->boolean('emergency'), fn ($q) => $q->where('is_emergency', true));
    }

    /** "01711-123 456" is a phone number a person typed; the rule wants digits only. */
    protected function prepare(Request $request): void
    {
        foreach (['phone', 'alt_phone'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => preg_replace('/[\s\-().]/', '', $request->input($field))]);
            }
        }
    }

    protected function rules(Request $request, Student $student, ?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'relation' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:20', new PhoneNumber],
            'alt_phone' => ['nullable', 'string', 'max:20', new PhoneNumber],
            'address' => ['nullable', 'string', 'max:255'],
            'is_emergency' => ['boolean'],
            'can_pickup' => ['boolean'],
            'priority' => ['required', 'integer', 'min:1', 'max:20'],
            'id_no' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/ ]*$/'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function afterValidation(Validator $validator, Request $request, Student $student, ?Model $record): void
    {
        $validator->after(function (Validator $v) use ($request) {
            // A contact that is neither someone to call nor someone who may collect the child has no purpose.
            if (! $request->boolean('is_emergency') && ! $request->boolean('can_pickup')) {
                $v->errors()->add('is_emergency', __('p9.contact_needs_a_role'));
            }
        });
    }

    protected function attributesFor(Student $student, ?Model $record, array $data, Request $request): array
    {
        unset($data['photo'], $data['remove_photo']);

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('students/contacts', 'public');
            $this->discard($record?->photo);
        } elseif ($record && $request->boolean('remove_photo')) {
            $this->discard($record->photo);
            $data['photo'] = null;
        }

        return $data;
    }

    /** Add the father / mother / guardian of the student's guardian record as a contact who may collect the child. */
    public function fromGuardian(Request $request, Student $student): RedirectResponse
    {
        $result = $this->care()->addContactFromGuardian($student, (string) $request->input('who'), $request->user());

        if (is_string($result)) {
            return redirect()->to($this->returnTo($request, $student))->with('error', $result);
        }

        return redirect()->to($this->returnTo($request, $student))->with('status', __('p9.saved', ['name' => $result->careLabel()]));
    }

    protected function beforeForceDelete(Model $model): void
    {
        $this->discard($model->photo);
    }

    private function discard(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }

    protected function detail(Model $record): array
    {
        return [
            __('ui.student') => $record->student?->full_name,
            __('ui.name') => $record->name,
            __('p9.f_relation') => $record->relation,
            __('ui.mobile') => $record->phone,
            __('p9.f_alt_phone') => $record->alt_phone,
            __('p9.f_address') => $record->address,
            __('p9.f_is_emergency') => $record->is_emergency ? __('p9.yes') : __('p9.no'),
            __('p9.f_can_pickup') => $record->can_pickup ? __('p9.yes') : __('p9.no'),
            __('p9.f_priority') => $record->priority,
            __('p9.f_id_no') => $record->id_no,
            __('ui.notes') => $record->notes,
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('p9.adm_no'), __('ui.student'), __('ui.name'), __('p9.f_relation'), __('ui.mobile'), __('p9.f_alt_phone'), __('p9.f_is_emergency'), __('p9.f_can_pickup'), __('p9.f_priority')];
    }

    protected function exportRow(Model $record): array
    {
        return [
            $record->student?->admission_no, $record->student?->full_name, $record->name, $record->relation,
            $record->phone, $record->alt_phone,
            $record->is_emergency ? __('p9.yes') : __('p9.no'), $record->can_pickup ? __('p9.yes') : __('p9.no'), $record->priority,
        ];
    }
}
