<?php

namespace Modules\AcademicCore\Services;

use App\Core\Rules\PhoneNumber;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentActivity;
use Modules\AcademicCore\Models\StudentContact;
use Modules\AcademicCore\Models\StudentHealthProfile;
use Modules\AcademicCore\Models\StudentHealthVisit;
use Modules\AcademicCore\Models\StudentMeasurement;
use Modules\AcademicCore\Models\StudentMeeting;
use Modules\AcademicCore\Models\StudentPickupLog;
use Modules\AcademicCore\Models\StudentVaccination;
use Modules\AcademicCore\Support\CareAccess;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Foundation\Models\BaseSetup;

/**
 * Everything a student's profile shows about care: health, emergency contacts and pickup,
 * meetings and counselling, clubs and awards.
 *
 * Each method takes the viewer (default: the signed-in user) and returns nothing the viewer
 * may not read - no care permission, no data; no `studentcare.confidential`, no confidential
 * meetings (not even in a count). The profile partials call the *Panel() methods; the
 * profile header can call summaryFor().
 */
class StudentCareService
{
    /** How many rows each profile table shows before it links to the full list. */
    public const PANEL_ROWS = 10;

    /**
     * The at-a-glance card: allergies, blood group, last measurement, follow-ups, contacts, awards, who may collect.
     *
     * @return array{allowed:bool, has_health_profile:bool, blood_group:?string, allergies:list<string>, conditions:list<string>,
     *         medications:list<string>, disabilities:list<string>, last_measurement:?array, vaccinations_due:int,
     *         upcoming_followups:Collection, followups_due_count:int, emergency_contacts_count:int,
     *         pickup_persons:Collection, awards_count:int, clubs:list<string>, activities_count:int}
     */
    public function summaryFor(Student $student, ?User $viewer = null): array
    {
        $viewer ??= auth()->user();

        $summary = [
            'allowed' => false,
            'has_health_profile' => false,
            'blood_group' => null,
            'allergies' => [],
            'conditions' => [],
            'medications' => [],
            'disabilities' => [],
            'last_measurement' => null,
            'vaccinations_due' => 0,
            'upcoming_followups' => collect(),
            'followups_due_count' => 0,
            'emergency_contacts_count' => 0,
            'pickup_persons' => collect(),
            'awards_count' => 0,
            'clubs' => [],
            'activities_count' => 0,
        ];

        if (! CareAccess::view($viewer)) {
            return $summary;
        }

        $profile = StudentHealthProfile::where('student_id', $student->id)->first();
        $last = StudentMeasurement::where('student_id', $student->id)->orderByDesc('measured_on')->orderByDesc('id')->first();
        $followUps = StudentMeeting::visibleTo($viewer)->where('student_id', $student->id)
            ->whereNotNull('follow_up_on')->where('follow_up_done', false)
            ->orderBy('follow_up_on')->limit(5)->get();

        $contacts = StudentContact::where('student_id', $student->id)->orderBy('priority')->orderBy('id')->get();
        $activities = StudentActivity::where('student_id', $student->id)->orderByDesc('activity_date')->get(['id', 'kind', 'title']);

        return [
            'allowed' => true,
            'has_health_profile' => $profile !== null,
            'blood_group' => $profile?->blood_group ?: $this->studentBloodGroup($student),
            'allergies' => $profile?->allergyList() ?? [],
            'conditions' => StudentHealthProfile::splitList($profile?->chronic_conditions),
            'medications' => StudentHealthProfile::splitList($profile?->current_medications),
            'disabilities' => StudentHealthProfile::splitList($profile?->disabilities),
            'last_measurement' => $last ? [
                'date' => $last->measured_on,
                'height_cm' => $last->height_cm,
                'weight_kg' => $last->weight_kg,
                'bmi' => $last->bmi,
            ] : null,
            'vaccinations_due' => StudentVaccination::where('student_id', $student->id)->whereNotNull('next_due_on')->whereDate('next_due_on', '<=', today())->count(),
            'upcoming_followups' => $followUps,
            'followups_due_count' => $followUps->filter(fn ($m) => $m->isFollowUpDue())->count(),
            'emergency_contacts_count' => $contacts->where('is_emergency', true)->count(),
            'pickup_persons' => $contacts->where('can_pickup', true)->values(),
            'awards_count' => $activities->where('kind', 'award')->count(),
            'clubs' => $activities->where('kind', 'club')->pluck('title')->unique()->values()->all(),
            'activities_count' => $activities->count(),
        ];
    }

    /** The people allowed to collect this student, most important first. */
    public function pickupPersons(Student $student): Collection
    {
        return StudentContact::where('student_id', $student->id)->where('can_pickup', true)
            ->orderBy('priority')->orderBy('id')->get();
    }

    /** Data for the health partial: profile, vaccinations, growth, nurse visits. */
    public function healthPanel(Student $student): array
    {
        $profile = StudentHealthProfile::where('student_id', $student->id)->first();
        $measurements = StudentMeasurement::where('student_id', $student->id)->orderByDesc('measured_on')->orderByDesc('id');
        $vaccinations = StudentVaccination::where('student_id', $student->id)->orderByDesc('given_on')->orderByDesc('id');
        $visits = StudentHealthVisit::where('student_id', $student->id)->with('recorder:id,name')->orderByDesc('visited_on')->orderByDesc('id');

        return [
            'profile' => $profile,
            'bloodGroup' => $profile?->blood_group ?: $this->studentBloodGroup($student),
            'vaccinations' => (clone $vaccinations)->limit(self::PANEL_ROWS)->get(),
            'vaccinationsTotal' => (clone $vaccinations)->count(),
            'measurements' => (clone $measurements)->limit(self::PANEL_ROWS)->get(),
            'measurementsTotal' => (clone $measurements)->count(),
            // Oldest first, for the growth chart.
            'growth' => (clone $measurements)->limit(24)->get()->reverse()->values(),
            'visits' => (clone $visits)->limit(self::PANEL_ROWS)->get(),
            'visitsTotal' => (clone $visits)->count(),
        ];
    }

    /** Data for the contacts partial: contacts, who may collect, recent pickups. */
    public function contactsPanel(Student $student): array
    {
        $contacts = StudentContact::where('student_id', $student->id)->orderBy('priority')->orderBy('id')->get();
        $pickups = StudentPickupLog::where('student_id', $student->id)->with(['recorder:id,name'])->orderByDesc('picked_up_at')->orderByDesc('id');

        return [
            'contacts' => $contacts,
            'pickupPersons' => $contacts->where('can_pickup', true)->values(),
            'pickups' => (clone $pickups)->limit(self::PANEL_ROWS)->get(),
            'pickupsTotal' => (clone $pickups)->count(),
            'guardianOptions' => $this->guardianOptions($student, $contacts),
        ];
    }

    /** Data for the meetings partial; confidential notes only when the viewer holds the permission. */
    public function meetingsPanel(Student $student, ?User $viewer = null): array
    {
        $viewer ??= auth()->user();
        $query = StudentMeeting::visibleTo($viewer)->where('student_id', $student->id)->with('recorder:id,name')
            ->orderByDesc('meeting_on')->orderByDesc('id');

        return [
            'meetings' => (clone $query)->limit(self::PANEL_ROWS)->get(),
            'meetingsTotal' => (clone $query)->count(),
            'followUps' => StudentMeeting::visibleTo($viewer)->where('student_id', $student->id)->followUpDue()->count(),
        ];
    }

    /** Data for the activities partial: clubs quick list, awards highlight, everything else. */
    public function activitiesPanel(Student $student): array
    {
        $all = StudentActivity::where('student_id', $student->id)
            ->orderByDesc('activity_date')->orderByDesc('id')->get();

        return [
            'clubs' => $all->where('kind', 'club')->values(),
            'awards' => $all->where('kind', 'award')->values(),
            'activities' => $all->take(self::PANEL_ROWS)->values(),
            'activitiesTotal' => $all->count(),
        ];
    }

    /**
     * Certificates already issued to this student (Documents module), for linking an award to its certificate.
     *
     * @return array<int,string> generation log id => "Template - date"
     */
    public function certificateLogsFor(Student $student): array
    {
        return DocumentGenerationLog::query()
            ->where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)
            ->where('holder_type', 'student')
            ->whereJsonContains('holder_ids', $student->id)
            ->with('template')
            ->orderByDesc('generated_at')
            ->limit(100)
            ->get()
            ->mapWithKeys(fn ($log) => [$log->id => ($log->template?->name ?? '#'.$log->template_id).' — '.($log->generated_at?->format('d M Y') ?? '')])
            ->all();
    }

    /** Whether a generation log is a certificate batch that covered this student. */
    public function certificateCoversStudent(int $logId, Student $student): bool
    {
        return DocumentGenerationLog::query()
            ->whereKey($logId)
            ->where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)
            ->where('holder_type', 'student')
            ->whereJsonContains('holder_ids', $student->id)
            ->exists();
    }

    /**
     * The guardian's people that could be offered as contacts and are not on the list yet.
     *
     * @return array<string,string> key (father|mother|guardian) => "Name (phone)"
     */
    public function guardianOptions(Student $student, ?Collection $existing = null): array
    {
        $existing ??= StudentContact::where('student_id', $student->id)->get();
        $options = [];

        foreach ($this->guardianPeople($student) as $who => $person) {
            $already = $existing->contains(fn ($c) => $this->phoneDigits($c->phone) === $this->phoneDigits($person['phone']));
            if (! $already) {
                $options[$who] = $person['name'].' ('.$person['phone'].')';
            }
        }

        return $options;
    }

    /**
     * Copies the father / mother / guardian from the student's guardian record into the contact list
     * (an emergency contact who may collect the child). Returns the new contact, or an error message.
     */
    public function addContactFromGuardian(Student $student, string $who, ?User $by = null): StudentContact|string
    {
        $person = $this->guardianPeople($student)[$who] ?? null;

        if (! $person) {
            return __('p9.guardian_has_no_such_person');
        }

        $phone = preg_replace('/[\s\-().]/', '', (string) $person['phone']);

        if (Validator::make(['phone' => $phone], ['phone' => ['required', new PhoneNumber]])->fails()) {
            return __('p9.guardian_phone_invalid', ['name' => $person['name']]);
        }

        $dupe = StudentContact::where('student_id', $student->id)->where('phone', $phone)->exists();
        if ($dupe) {
            return __('p9.contact_already_listed', ['name' => $person['name']]);
        }

        return StudentContact::create([
            'student_id' => $student->id,
            'name' => $person['name'],
            'relation' => $person['relation'],
            'phone' => $phone,
            'address' => $person['address'] ?? null,
            'is_emergency' => true,
            'can_pickup' => true,
            'priority' => $this->nextPriority($student),
            'recorded_by' => ($by ?? auth()->user())?->id,
        ]);
    }

    /** The next free "call this one" position for a student's contacts. */
    public function nextPriority(Student $student): int
    {
        return min(20, 1 + (int) StudentContact::withTrashed()->where('student_id', $student->id)->max('priority'));
    }

    /** BMI helper kept here so views and tests share one definition. */
    public function bmi(mixed $heightCm, mixed $weightKg): ?float
    {
        return StudentMeasurement::bmiFor($heightCm, $weightKg);
    }

    /** @return array<string,array{name:string,phone:string,relation:string,address:?string}> */
    private function guardianPeople(Student $student): array
    {
        $g = $student->guardian()->first();
        $people = [];

        if (! $g) {
            return $people;
        }

        foreach (['father' => 'rel_father', 'mother' => 'rel_mother'] as $who => $rel) {
            if (filled($g->{$who.'_name'}) && filled($g->{$who.'_mobile'})) {
                $people[$who] = ['name' => $g->{$who.'_name'}, 'phone' => $g->{$who.'_mobile'}, 'relation' => __('p9.'.$rel), 'address' => $g->guardian_address];
            }
        }

        if (filled($g->guardian_name) && filled($g->guardian_mobile)) {
            $people['guardian'] = ['name' => $g->guardian_name, 'phone' => $g->guardian_mobile, 'relation' => $g->guardian_relation ?: __('p9.rel_guardian'), 'address' => $g->guardian_address];
        }

        return $people;
    }

    private function phoneDigits(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone);
    }

    private function studentBloodGroup(Student $student): ?string
    {
        return $student->blood_group_id ? BaseSetup::query()->whereKey($student->blood_group_id)->value('name') : null;
    }
}
