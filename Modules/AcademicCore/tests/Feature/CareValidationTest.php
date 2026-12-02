<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentContact;
use Modules\AcademicCore\Models\StudentHealthProfile;
use Modules\AcademicCore\Models\StudentMeasurement;
use Modules\AcademicCore\Services\StudentCareService;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use Modules\Documents\Models\DocumentGenerationLog;
use Tests\TestCase;

/** Realistic ranges, no future dates, nothing before the student was born, the project's phone rule, BMI. */
class CareValidationTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = $this->admitStudent('Range Student', ['date_of_birth' => now()->subYears(10)->toDateString()]);
    }

    private function store(string $kind, array $override)
    {
        return $this->post($this->storeUrl($kind, $this->student), $this->carePayload($kind, $override));
    }

    public function test_height_and_weight_must_be_realistic(): void
    {
        $this->store('measurements', ['height_cm' => 29, 'weight_kg' => 25])->assertSessionHasErrors('height_cm');
        $this->store('measurements', ['height_cm' => 251, 'weight_kg' => 25])->assertSessionHasErrors('height_cm');
        $this->store('measurements', ['height_cm' => 120, 'weight_kg' => 1.9])->assertSessionHasErrors('weight_kg');
        $this->store('measurements', ['height_cm' => 120, 'weight_kg' => 251])->assertSessionHasErrors('weight_kg');
        $this->store('measurements', ['height_cm' => 'tall', 'weight_kg' => 25])->assertSessionHasErrors('height_cm');
        $this->store('measurements', ['height_cm' => null, 'weight_kg' => null])->assertSessionHasErrors(['height_cm', 'weight_kg']);
        $this->assertSame(0, StudentMeasurement::count());

        // The edges themselves are allowed (a 30 cm / 2 kg reading is a BMI of 22).
        $this->store('measurements', ['height_cm' => 30, 'weight_kg' => 2])->assertSessionHasNoErrors();
        $this->store('measurements', ['height_cm' => 250, 'weight_kg' => 100])->assertSessionHasNoErrors();
        $this->assertSame(2, StudentMeasurement::count());
    }

    public function test_a_height_and_weight_that_cannot_both_be_true_are_refused(): void
    {
        // 30 cm and 250 kg would be a BMI of 2777.
        $this->store('measurements', ['height_cm' => 30, 'weight_kg' => 250])->assertSessionHasErrors('weight_kg');
        $this->store('measurements', ['height_cm' => 250, 'weight_kg' => 2])->assertSessionHasErrors('weight_kg');
        $this->assertSame(0, StudentMeasurement::count());
    }

    public function test_bmi_is_computed_from_height_and_weight_and_cannot_be_typed(): void
    {
        $this->store('measurements', ['height_cm' => 150, 'weight_kg' => 45, 'bmi' => 99])->assertSessionHasNoErrors();

        $m = StudentMeasurement::firstOrFail();
        $this->assertEquals(20.0, $m->bmi);
        $this->assertSame(20.0, StudentMeasurement::bmiFor(150, 45));
        $this->assertSame(22.9, StudentMeasurement::bmiFor(175, 70));
        $this->assertNull(StudentMeasurement::bmiFor(null, 45));
        $this->assertSame(StudentMeasurement::bmiFor(150, 45), app(StudentCareService::class)->bmi(150, 45));

        // Editing the weight recomputes it.
        $this->put(route('academic.students.care.measurements.update', [$this->student, $m]), $this->carePayload('measurements', ['height_cm' => 150, 'weight_kg' => 54]))->assertSessionHasNoErrors();
        $this->assertEquals(24.0, $m->fresh()->bmi);
    }

    public function test_growth_history_keeps_every_reading_in_date_order(): void
    {
        $this->store('measurements', ['measured_on' => now()->subMonths(6)->toDateString(), 'height_cm' => 140, 'weight_kg' => 35]);
        $this->store('measurements', ['measured_on' => now()->toDateString(), 'height_cm' => 146, 'weight_kg' => 39]);

        $panel = app(StudentCareService::class)->healthPanel($this->student);

        $this->assertSame(2, $panel['measurementsTotal']);
        $this->assertEquals(146, (float) $panel['measurements']->first()->height_cm, 'newest first in the table');
        $this->assertEquals(140, (float) $panel['growth']->first()->height_cm, 'oldest first for the chart');
    }

    public function test_dates_cannot_be_in_the_future(): void
    {
        $tomorrow = now()->addDay()->toDateString();

        $this->store('measurements', ['measured_on' => $tomorrow])->assertSessionHasErrors('measured_on');
        $this->store('visits', ['visited_on' => $tomorrow])->assertSessionHasErrors('visited_on');
        $this->store('vaccinations', ['given_on' => $tomorrow])->assertSessionHasErrors('given_on');
        $this->store('meetings', ['meeting_on' => $tomorrow])->assertSessionHasErrors('meeting_on');
        $this->store('activities', ['activity_date' => $tomorrow])->assertSessionHasErrors('activity_date');
        $this->store('pickups', ['picked_up_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('picked_up_at');
    }

    public function test_nothing_can_be_dated_before_the_student_was_born(): void
    {
        $beforeBirth = now()->subYears(11)->toDateString();

        $this->store('vaccinations', ['given_on' => $beforeBirth])->assertSessionHasErrors('given_on');
        $this->store('measurements', ['measured_on' => $beforeBirth])->assertSessionHasErrors('measured_on');
        $this->store('visits', ['visited_on' => $beforeBirth])->assertSessionHasErrors('visited_on');
        $this->store('activities', ['activity_date' => $beforeBirth])->assertSessionHasErrors('activity_date');

        $this->store('vaccinations', ['given_on' => now()->subYears(9)->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_the_next_vaccine_dose_cannot_be_before_the_one_given(): void
    {
        $this->store('vaccinations', ['given_on' => now()->toDateString(), 'next_due_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('next_due_on');
        $this->store('vaccinations', ['dose_no' => 0])->assertSessionHasErrors('dose_no');
        $this->store('vaccinations', ['dose_no' => 21])->assertSessionHasErrors('dose_no');
        $this->store('vaccinations', ['next_due_on' => now()->addMonths(6)->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_a_contact_phone_follows_the_project_phone_rule_and_formatting_is_forgiven(): void
    {
        $this->store('contacts', ['phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->store('contacts', ['phone' => '123'])->assertSessionHasErrors('phone');
        $this->store('contacts', ['phone' => '01711000001', 'alt_phone' => 'nope'])->assertSessionHasErrors('alt_phone');
        $this->assertSame(0, StudentContact::count());

        $this->store('contacts', ['phone' => '+880 1711-000 002'])->assertSessionHasNoErrors();
        $this->assertSame('+8801711000002', StudentContact::firstOrFail()->phone);
    }

    public function test_a_contact_must_be_someone_to_call_or_someone_who_may_collect(): void
    {
        $this->store('contacts', ['is_emergency' => 0, 'can_pickup' => 0])->assertSessionHasErrors('is_emergency');
        $this->store('contacts', ['priority' => 0])->assertSessionHasErrors('priority');
        $this->store('contacts', ['priority' => 21])->assertSessionHasErrors('priority');
        $this->store('contacts', ['id_no' => '<script>'])->assertSessionHasErrors('id_no');
        $this->store('contacts', ['is_emergency' => 0, 'can_pickup' => 1])->assertSessionHasNoErrors();
    }

    public function test_a_contact_photo_is_stored_and_replaced(): void
    {
        Storage::fake('public');

        $this->store('contacts', ['photo' => UploadedFile::fake()->image('a.jpg', 100, 100)])->assertSessionHasNoErrors();
        $contact = StudentContact::firstOrFail();
        Storage::disk('public')->assertExists($contact->photo);
        $first = $contact->photo;

        $this->store('contacts', ['photo' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('photo');

        $this->put(route('academic.students.care.contacts.update', [$this->student, $contact]), $this->carePayload('contacts', ['photo' => UploadedFile::fake()->image('b.png', 100, 100)]))->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($contact->fresh()->photo);
    }

    public function test_the_health_profile_validates_and_is_one_row_per_student(): void
    {
        $url = route('academic.students.care.health.update', $this->student);

        $this->put($url, ['blood_group' => 'Z+'])->assertSessionHasErrors('blood_group');
        $this->put($url, ['doctor_phone' => 'call me'])->assertSessionHasErrors('doctor_phone');

        $this->put($url, ['blood_group' => 'O+', 'allergies' => "Peanuts, Dust;\nPollen, peanuts"])->assertSessionHasNoErrors();
        $this->put($url, ['blood_group' => 'A-', 'allergies' => 'Peanuts'])->assertSessionHasNoErrors();

        $this->assertSame(1, StudentHealthProfile::where('student_id', $this->student->id)->count());
        $this->assertSame('A-', StudentHealthProfile::firstOrFail()->blood_group);
        $this->assertSame(['Peanuts', 'Dust', 'Pollen'], StudentHealthProfile::splitList("Peanuts, Dust;\nPollen, Peanuts"));
    }

    public function test_a_cleared_health_profile_comes_back_when_it_is_saved_again(): void
    {
        $url = route('academic.students.care.health.update', $this->student);
        $this->put($url, ['blood_group' => 'B+'])->assertSessionHasNoErrors();

        $this->delete(route('academic.students.care.health.destroy', $this->student))->assertRedirect();
        $this->assertSame(0, StudentHealthProfile::count());

        $this->put($url, ['blood_group' => 'AB+'])->assertSessionHasNoErrors();
        $this->assertSame(1, StudentHealthProfile::withTrashed()->count());
        $this->assertSame('AB+', StudentHealthProfile::firstOrFail()->blood_group);
    }

    public function test_meeting_enums_dates_and_lengths(): void
    {
        $this->store('meetings', ['kind' => 'gossip'])->assertSessionHasErrors('kind');
        $this->store('meetings', ['summary' => ''])->assertSessionHasErrors('summary');
        $this->store('meetings', ['summary' => str_repeat('x', 5001)])->assertSessionHasErrors('summary');
        $this->store('meetings', ['meeting_on' => now()->toDateString(), 'follow_up_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('follow_up_on');
        $this->store('meetings', ['follow_up_on' => now()->addWeek()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_activity_enums_dates_and_the_certificate_must_belong_to_the_student(): void
    {
        $this->store('activities', ['kind' => 'hobby'])->assertSessionHasErrors('kind');
        $this->store('activities', ['level' => 'galactic'])->assertSessionHasErrors('level');
        $this->store('activities', ['end_date' => now()->subDay()->toDateString()])->assertSessionHasErrors('end_date');

        $other = $this->admitStudent('Other Winner');
        $theirs = DocumentGenerationLog::create(['document_type' => 'certificate', 'template_id' => 1, 'holder_type' => 'student', 'holder_ids' => [$other->id], 'holder_count' => 1, 'generated_at' => now()]);
        $mine = DocumentGenerationLog::create(['document_type' => 'certificate', 'template_id' => 1, 'holder_type' => 'student', 'holder_ids' => [$this->student->id], 'holder_count' => 1, 'generated_at' => now()]);

        $this->store('activities', ['kind' => 'award', 'certificate_log_id' => $theirs->id])->assertSessionHasErrors('certificate_log_id');
        $this->store('activities', ['kind' => 'award', 'certificate_log_id' => $mine->id])->assertSessionHasNoErrors();

        $this->assertSame($mine->id, \Modules\AcademicCore\Models\StudentActivity::firstOrFail()->certificate_log_id);
        $this->assertArrayHasKey($mine->id, app(StudentCareService::class)->certificateLogsFor($this->student));
        $this->assertArrayNotHasKey($theirs->id, app(StudentCareService::class)->certificateLogsFor($this->student));
    }

    public function test_a_return_url_only_ever_leads_back_into_this_site(): void
    {
        $response = $this->post($this->storeUrl('visits', $this->student).'?return=https://evil.example/x', $this->carePayload('visits'));
        $response->assertRedirect(route('academic.students.care.index', $this->student));

        $this->post($this->storeUrl('visits', $this->student).'?return=//evil.example', $this->carePayload('visits'))
            ->assertRedirect(route('academic.students.care.index', $this->student));

        $this->post($this->storeUrl('visits', $this->student).'?return=/academic/care/visits', $this->carePayload('visits'))
            ->assertRedirect(url('/academic/care/visits'));
    }
}
