<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentContact;
use Modules\AcademicCore\Models\StudentHealthProfile;
use Modules\AcademicCore\Models\StudentPickupLog;
use Modules\AcademicCore\Services\StudentCareService;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use Tests\TestCase;

/** Who may collect a student, who actually did, "add from guardian", and the at-a-glance summary. */
class CarePickupAndContactsTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Collected Child');
    }

    private function contact(string $name, array $override = []): StudentContact
    {
        return $this->createCare('contacts', $this->student, ['name' => $name, 'phone' => '0171100'.random_int(1000, 9999)] + $override);
    }

    public function test_only_contacts_marked_may_collect_are_the_permitted_pickup_persons_in_priority_order(): void
    {
        $this->contact('Second Person', ['priority' => 2, 'can_pickup' => 1]);
        $this->contact('First Person', ['priority' => 1, 'can_pickup' => 1]);
        $this->contact('Call Only', ['priority' => 3, 'can_pickup' => 0, 'is_emergency' => 1]);
        $gone = $this->contact('Removed Person', ['priority' => 4, 'can_pickup' => 1]);
        $gone->delete();

        $names = app(StudentCareService::class)->pickupPersons($this->student)->pluck('name')->all();

        $this->assertSame(['First Person', 'Second Person'], $names);
    }

    public function test_a_pickup_by_a_listed_person_is_recorded_as_authorised(): void
    {
        $contact = $this->contact('Aunt Salma', ['can_pickup' => 1]);

        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['student_contact_id' => $contact->id, 'picked_up_by' => null, 'reason' => 'Doctor']))
            ->assertSessionHasNoErrors();

        $log = StudentPickupLog::firstOrFail();
        $this->assertTrue($log->was_authorised);
        $this->assertSame('Aunt Salma', $log->picked_up_by);
        $this->assertSame($contact->id, $log->student_contact_id);
    }

    public function test_a_pickup_by_someone_unlisted_is_allowed_but_flagged(): void
    {
        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['picked_up_by' => 'A Stranger']))->assertSessionHasNoErrors();

        $log = StudentPickupLog::firstOrFail();
        $this->assertFalse($log->was_authorised);
        $this->assertNull($log->student_contact_id);

        $this->get(route('academic.care.pickups.index', ['unlisted' => 1]))->assertOk()->assertViewHas('items', fn ($p) => $p->total() === 1)->assertSee('A Stranger');
    }

    public function test_a_contact_who_may_not_collect_cannot_be_recorded_as_the_person_who_collected(): void
    {
        $callOnly = $this->contact('Call Only', ['can_pickup' => 0, 'is_emergency' => 1]);

        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['student_contact_id' => $callOnly->id]))
            ->assertSessionHasErrors('student_contact_id');
        $this->assertSame(0, StudentPickupLog::count());

        // Nor can another student's contact.
        $other = $this->admitStudent('Other Child');
        $theirs = $this->createCare('contacts', $other, ['name' => 'Their Mum', 'can_pickup' => 1]);
        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['student_contact_id' => $theirs->id]))
            ->assertSessionHasErrors('student_contact_id');
    }

    public function test_a_pickup_needs_a_person_and_a_reason(): void
    {
        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['picked_up_by' => null]))->assertSessionHasErrors('picked_up_by');
        $this->post($this->storeUrl('pickups', $this->student), $this->carePayload('pickups', ['reason' => null]))->assertSessionHasErrors('reason');
    }

    public function test_the_pickup_form_offers_only_the_authorised_people(): void
    {
        $this->contact('Allowed One', ['can_pickup' => 1]);
        $this->contact('Blocked Person', ['can_pickup' => 0, 'is_emergency' => 1]);

        $this->get(route('academic.students.care.pickups.create', $this->student))->assertOk()->assertSee('Allowed One (Uncle) —', false)->assertDontSee('Blocked Person (Uncle) —', false);
    }

    public function test_contacts_can_be_added_from_the_guardian_once(): void
    {
        $guardian = Guardian::create([
            'father_name' => 'Abdul Karim', 'father_mobile' => '01811-222333',
            'mother_name' => 'Rokeya Begum', 'mother_mobile' => '01911222333',
            'guardian_name' => 'Jamal Uddin', 'guardian_mobile' => 'not a number', 'guardian_relation' => 'Uncle',
        ]);
        $this->student->update(['guardian_id' => $guardian->id]);

        $options = app(StudentCareService::class)->guardianOptions($this->student);
        $this->assertSame(['father', 'mother', 'guardian'], array_keys($options));

        $url = route('academic.students.care.contacts.from-guardian', $this->student);
        $this->post($url, ['who' => 'father'])->assertSessionHas('status');

        $father = StudentContact::where('name', 'Abdul Karim')->firstOrFail();
        $this->assertSame('01811222333', $father->phone);
        $this->assertTrue($father->can_pickup && $father->is_emergency);

        // Already listed.
        $this->post($url, ['who' => 'father'])->assertSessionHas('error');
        $this->assertSame(1, StudentContact::where('name', 'Abdul Karim')->count());

        // A guardian phone that is not a phone number is refused, not stored.
        $this->post($url, ['who' => 'guardian'])->assertSessionHas('error');
        $this->assertSame(0, StudentContact::where('name', 'Jamal Uddin')->count());

        // Nobody by that name.
        $this->post($url, ['who' => 'cousin'])->assertSessionHas('error');

        $this->assertSame(['mother', 'guardian'], array_keys(app(StudentCareService::class)->guardianOptions($this->student)));
    }

    public function test_the_summary_collects_allergies_blood_group_last_measurement_contacts_and_awards(): void
    {
        StudentHealthProfile::create(['student_id' => $this->student->id, 'blood_group' => 'B+', 'allergies' => 'Peanuts, Eggs']);
        $this->createCare('measurements', $this->student, ['measured_on' => now()->subMonth()->toDateString(), 'height_cm' => 130, 'weight_kg' => 30]);
        $this->createCare('measurements', $this->student, ['height_cm' => 140, 'weight_kg' => 36]);
        $this->createCare('vaccinations', $this->student, ['next_due_on' => now()->toDateString()]);
        $this->contact('Emergency Only', ['can_pickup' => 0, 'is_emergency' => 1]);
        $this->contact('May Collect', ['can_pickup' => 1, 'is_emergency' => 1]);
        $this->createCare('activities', $this->student, ['kind' => 'award', 'title' => 'Spelling Bee', 'position' => '1st']);
        $this->createCare('activities', $this->student, ['kind' => 'club', 'title' => 'Chess Club']);
        $this->createCare('meetings', $this->student, ['follow_up_on' => now()->addDays(3)->toDateString()]);

        $s = app(StudentCareService::class)->summaryFor($this->student);

        $this->assertTrue($s['allowed']);
        $this->assertSame('B+', $s['blood_group']);
        $this->assertSame(['Peanuts', 'Eggs'], $s['allergies']);
        $this->assertEquals(140, (float) $s['last_measurement']['height_cm']);
        $this->assertEquals(18.4, (float) $s['last_measurement']['bmi']);
        $this->assertSame(1, $s['vaccinations_due']);
        $this->assertSame(2, $s['emergency_contacts_count']);
        $this->assertSame(['May Collect'], $s['pickup_persons']->pluck('name')->all());
        $this->assertSame(1, $s['awards_count']);
        $this->assertSame(['Chess Club'], $s['clubs']);
        $this->assertSame(2, $s['activities_count']);
        $this->assertCount(1, $s['upcoming_followups']);
        $this->assertSame(0, $s['followups_due_count']);
    }

    public function test_the_summary_is_empty_for_someone_without_the_permission(): void
    {
        StudentHealthProfile::create(['student_id' => $this->student->id, 'blood_group' => 'B+', 'allergies' => 'Peanuts']);
        $this->actingAsWith(['students.view'], 'no-care');

        $s = app(StudentCareService::class)->summaryFor($this->student);

        $this->assertFalse($s['allowed']);
        $this->assertNull($s['blood_group']);
        $this->assertSame([], $s['allergies']);
        $this->assertSame(0, $s['emergency_contacts_count']);
    }

    public function test_a_student_with_no_health_data_has_an_empty_summary(): void
    {
        $this->assertNull(app(StudentCareService::class)->summaryFor($this->student)['blood_group']);
        $this->assertFalse(app(StudentCareService::class)->summaryFor($this->student)['has_health_profile']);
    }
}
