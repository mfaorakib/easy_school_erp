<?php

namespace Modules\Documents\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Documents\Database\Seeders\DocumentsDatabaseSeeder;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\DocumentSerial;
use Modules\Documents\Services\DocumentSerials;
use Modules\Documents\Services\DocumentService;
use Modules\Documents\Support\DefaultTemplates;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Foundation\Database\Seeders\BaseGroupSeeder;
use Modules\Foundation\Models\BaseSetup;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Tests\TestCase;

/**
 * The default certificate / letter set, the printed serial numbers, the additive data migration,
 * and the bulk-print rules of the Certificates and ID cards screens.
 */
class DefaultTemplatesAndSerialsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_STUDENT = [
        'Testimonial', 'Bonafide / Studentship Certificate', 'Date of Birth Certificate', 'Study Certificate',
        'Merit / Achievement Certificate', 'Participation Certificate', 'Sports / Co-curricular Certificate', 'Appreciation Certificate',
    ];

    private const NEW_STAFF = ['Joining Letter', 'Relieving / Release Letter', 'Salary Certificate', 'Warning Letter', 'Promotion Letter'];

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->seed(BaseGroupSeeder::class);
        $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
    }

    // ----------------------------------------------------------------- fixtures

    private function gender(string $name): int
    {
        return (int) BaseSetup::where('name', $name)->value('id');
    }

    /** A pupil with both parents, a gender, a birth date, an admission date and an exam result: every field a template can ask for. */
    private function student(string $first = 'Nusrat', string $last = 'Jahan', array $over = []): Student
    {
        $guardian = Guardian::create(['father_name' => 'Abdul Karim', 'mother_name' => 'Rahima Begum', 'guardian_name' => 'Abdul Karim', 'guardian_mobile' => '0171'.random_int(1000000, 9999999), 'is_active' => true]);

        return app(StudentAdmissionService::class)->admit($over + [
            'first_name' => $first, 'last_name' => $last, 'guardian_id' => $guardian->id,
            'gender_id' => $this->gender('Female'), 'date_of_birth' => '2012-05-12', 'admission_date' => '2024-01-10',
        ] + $this->placement);
    }

    private function examResult(Student $student): ExamResult
    {
        $exam = Exam::create(['name' => 'Annual Examination 2026', 'is_active' => true]);

        return ExamResult::create([
            'exam_id' => $exam->id, 'student_id' => $student->id, 'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id'],
            'total_marks' => 480, 'total_full_mark' => 500, 'gpa' => 5, 'grade' => 'A+', 'is_pass' => true, 'position' => 1,
        ]);
    }

    private function staff(array $over = []): Staff
    {
        $designation = Designation::firstOrCreate(['title' => 'Senior Teacher'], ['is_active' => true]);
        $department = Department::firstOrCreate(['name' => 'Science'], ['is_active' => true]);

        return app(StaffService::class)->create($over + [
            'first_name' => 'Farhana', 'last_name' => 'Akter', 'role' => 'teacher', 'mobile' => '01711'.random_int(100000, 999999), 'is_active' => true,
            'designation_id' => $designation->id, 'department_id' => $department->id, 'gender_id' => $this->gender('Female'),
            'date_of_joining' => '2022-03-01', 'leaving_date' => '2026-11-30', 'basic_salary' => 25000, 'qualification' => 'M.Sc., B.Ed.',
        ]);
    }

    private function template(string $name, string $holder = 'student', string $body = '<p>{{name}} {{serial_no}}</p>'): CertificateTemplate
    {
        return CertificateTemplate::create(['name' => $name, 'holder_type' => $holder, 'body' => $body, 'orientation' => 'landscape', 'is_active' => true]);
    }

    private function migration(): object
    {
        return require base_path('Modules/Documents/database/migrations/2026_12_01_930002_add_missing_default_certificate_templates.php');
    }

    private function year(): int
    {
        return (int) date('Y');
    }

    // ----------------------------------------------------------------- Task 1: the default set

    public function test_the_seeder_installs_the_full_set_once_and_every_body_carries_the_serial(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $this->seed(DocumentsDatabaseSeeder::class);   // twice: still one of each

        $names = CertificateTemplate::pluck('name')->all();
        foreach (array_merge(self::NEW_STUDENT, self::NEW_STAFF, ['Character Certificate', 'Transfer Certificate', 'Experience Certificate', 'Appointment Letter']) as $name) {
            $this->assertSame(1, count(array_keys($names, $name, true)), $name.' should be seeded exactly once');
        }
        $this->assertCount(17, $names);

        foreach (CertificateTemplate::all() as $t) {
            $this->assertStringContainsString('{{serial_no}}', $t->body, $t->name);
            $this->assertNotEmpty($t->heading, $t->name);
        }

        $this->assertSame('student', CertificateTemplate::where('name', 'Testimonial')->value('holder_type'));
        $this->assertSame('staff', CertificateTemplate::where('name', 'Salary Certificate')->value('holder_type'));
    }

    public function test_every_student_template_resolves_for_a_real_student_with_no_placeholder_left_over(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $student = $this->student();
        $this->examResult($student);
        $svc = app(DocumentService::class);

        foreach (CertificateTemplate::where('holder_type', 'student')->get() as $t) {
            $html = $svc->resolveCertificate($t, $student, 'CERT-2026-000042');

            $this->assertStringNotContainsString('{{', $html, $t->name.' left a placeholder');
            $this->assertStringNotContainsString('}}', $html, $t->name);
            $this->assertStringContainsString('Nusrat Jahan', $html, $t->name);
            $this->assertStringContainsString('CERT-2026-000042', $html, $t->name);
            $this->assertStringNotContainsString('Class Class', $html, $t->name);
        }
    }

    public function test_the_student_templates_say_the_right_things(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $student = $this->student();
        $this->examResult($student);
        $svc = app(DocumentService::class);
        $resolve = fn (string $name) => $svc->resolveCertificate(CertificateTemplate::where('name', $name)->firstOrFail(), $student, 'CERT-2026-000001');

        $testimonial = $resolve('Testimonial');
        $this->assertStringContainsString('daughter of Abdul Karim and Rahima Begum,', $testimonial);   // parentage follows the gender
        $this->assertStringContainsString('she bears a good moral character', $testimonial);
        $this->assertStringContainsString('Test Class (Section A)', $testimonial);

        $dob = $resolve('Date of Birth Certificate');
        $this->assertStringContainsString('12 May 2012', $dob);
        $this->assertStringContainsString('(Twelfth of May, Two Thousand Twelve)', $dob);

        $this->assertStringContainsString('since 10 Jan 2024', $resolve('Study Certificate'));
        $this->assertStringContainsString('Annual Examination 2026: GPA 5.00, Grade A+, Position 1', $resolve('Merit / Achievement Certificate'));
    }

    public function test_an_unknown_parent_or_gender_degrades_to_neutral_wording_not_a_gap(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rafi'] + $this->placement);   // no guardian, no gender, no birth date
        $html = app(DocumentService::class)->resolveCertificate(CertificateTemplate::where('name', 'Testimonial')->firstOrFail(), $student, 'CERT-2026-000001');

        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('he/she bears a good moral character', $html);
        $this->assertStringNotContainsString(' of ,', $html);
        $this->assertStringNotContainsString(' and ,', $html);
    }

    public function test_every_staff_template_resolves_for_a_real_staff_member(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $staff = $this->staff();
        $svc = app(DocumentService::class);

        foreach (CertificateTemplate::where('holder_type', 'staff')->get() as $t) {
            $html = $svc->resolveCertificate($t, $staff, 'CERT-2026-000007');

            $this->assertStringNotContainsString('{{', $html, $t->name.' left a placeholder');
            $this->assertStringContainsString('Farhana Akter', $html, $t->name);
            $this->assertStringContainsString('Senior Teacher', $html, $t->name);
            $this->assertStringContainsString('CERT-2026-000007', $html, $t->name);
        }

        $salary = $svc->resolveCertificate(CertificateTemplate::where('name', 'Salary Certificate')->firstOrFail(), $staff, 'X');
        $this->assertStringContainsString('25,000.00', $salary);
        $this->assertStringContainsString('Science', $salary);
        $this->assertStringContainsString('01 Mar 2022', $salary);

        $relieving = $svc->resolveCertificate(CertificateTemplate::where('name', 'Relieving / Release Letter')->firstOrFail(), $staff, 'X');
        $this->assertStringContainsString('30 Nov 2026', $relieving);
        $this->assertStringContainsString('4 years 8 months', $relieving);
    }

    public function test_salary_appears_only_on_a_template_that_asks_for_it(): void
    {
        $this->seed(DocumentsDatabaseSeeder::class);
        $staff = $this->staff();
        $svc = app(DocumentService::class);

        foreach (CertificateTemplate::where('holder_type', 'staff')->where('name', '!=', 'Salary Certificate')->get() as $t) {
            $this->assertStringNotContainsString('25,000', $svc->resolveCertificate($t, $staff, 'X'), $t->name);
        }
    }

    public function test_the_new_placeholders_are_known_labelled_and_savable_in_a_template(): void
    {
        $keys = array_column(app(DocumentService::class)->placeholders(), 'key');
        foreach (['serial_no', 'dob', 'dob_words', 'father_name', 'mother_name', 'parentage', 'he_she', 'gpa', 'result', 'department', 'salary', 'school_address', 'admission_date'] as $k) {
            $this->assertContains($k, $keys);
        }

        foreach (app(DocumentService::class)->placeholders() as $p) {
            $this->assertStringStartsNotWith('p4.', $p['label'], $p['key'].' has no translation');
        }

        $this->post(route('documents.certificateTemplates.store'), [
            'name' => 'Own', 'holder_type' => 'student', 'orientation' => 'landscape', 'is_active' => '1',
            'body' => '<p>{{serial_no}} {{name}} {{dob}} {{father_name}} {{gpa}}</p>',
        ])->assertSessionHasNoErrors();
    }

    // ----------------------------------------------------------------- the additive data migration

    public function test_the_migration_adds_only_the_missing_templates_and_is_idempotent(): void
    {
        // A school that already has one template (so it is not a fresh install) and edited it.
        $mine = $this->template('Character Certificate', 'student', '<p>My own wording for {{name}}</p>');

        $this->migration()->up();

        $this->assertSame(13, CertificateTemplate::count() - 1);
        $this->assertSame('<p>My own wording for {{name}}</p>', $mine->fresh()->body, 'an edited template is never overwritten');
        foreach (array_merge(self::NEW_STUDENT, self::NEW_STAFF) as $name) {
            $this->assertSame(1, CertificateTemplate::where('name', $name)->count(), $name);
        }
        $this->assertStringContainsString('{{serial_no}}', CertificateTemplate::where('name', 'Warning Letter')->value('body'));

        $before = CertificateTemplate::withTrashed()->orderBy('id')->get(['id', 'name', 'body', 'updated_at'])->toArray();
        $this->migration()->up();
        $this->migration()->up();
        $this->assertSame($before, CertificateTemplate::withTrashed()->orderBy('id')->get(['id', 'name', 'body', 'updated_at'])->toArray(), 'a re-run changes nothing');
    }

    public function test_the_migration_does_not_overwrite_or_resurrect_a_template_the_school_edited_or_deleted(): void
    {
        $this->template('Character Certificate');   // makes it an existing install
        $edited = $this->template('Testimonial', 'student', '<p>Our Testimonial</p>');
        $edited->update(['heading' => 'Our heading']);
        $deleted = $this->template('Joining Letter', 'staff', '<p>old</p>');
        $deleted->delete();

        $this->migration()->up();

        $this->assertSame('<p>Our Testimonial</p>', $edited->fresh()->body);
        $this->assertSame('Our heading', $edited->fresh()->heading);
        $this->assertSame(1, CertificateTemplate::withTrashed()->where('name', 'Joining Letter')->count(), 'no twin of a trashed template');
        $this->assertSoftDeleted($deleted);
    }

    public function test_the_migration_upgrades_an_untouched_legacy_default_but_never_an_edited_one(): void
    {
        $legacy = DefaultTemplates::legacyBodies();
        $untouched = $this->template('Transfer Certificate', 'student', $legacy['Transfer Certificate']);
        $edited = $this->template('Character Certificate', 'student', $legacy['Character Certificate'].' ');   // one trailing space
        $caseOnly = $this->template('Experience Certificate', 'staff', strtoupper($legacy['Experience Certificate']));

        $this->migration()->up();

        $this->assertStringContainsString('{{serial_no}}', $untouched->fresh()->body);
        $this->assertStringNotContainsString('Class {{class}}', $untouched->fresh()->body);
        $this->assertSame($legacy['Character Certificate'].' ', $edited->fresh()->body);
        $this->assertSame(strtoupper($legacy['Experience Certificate']), $caseOnly->fresh()->body);
    }

    public function test_the_migration_leaves_a_fresh_install_to_the_seeder_and_a_missing_table_alone(): void
    {
        $this->assertSame(0, CertificateTemplate::withTrashed()->count());
        $this->migration()->up();
        $this->assertSame(0, CertificateTemplate::withTrashed()->count(), 'empty table = fresh install, the seeder fills it');

        Schema::shouldReceive('hasTable')->once()->with('certificate_templates')->andReturn(false);
        $this->migration()->up();   // would throw on a missing table if it did not check
        $this->addToAssertionCount(1);
    }

    // ----------------------------------------------------------------- Task 2: serial numbers

    private function generate(CertificateTemplate $t, array $ids, string $query = '')
    {
        return $this->post(route('documents.certificates.generate').$query, ['template_id' => $t->id, 'holder_ids' => $ids]);
    }

    public function test_every_issued_certificate_gets_a_unique_sequential_serial_printed_on_it(): void
    {
        $t = $this->template('Bonafide');
        $a = $this->student('Aamina');
        $b = $this->student('Bilal');
        $c = $this->student('Chowdhury');
        $y = $this->year();

        $html = $this->generate($t, [$a->id, $b->id, $c->id])->assertOk()->getContent();

        foreach ([1, 2, 3] as $n) {
            $this->assertSame(1, substr_count($html, sprintf('CERT-%d-%06d', $y, $n)), 'serial '.$n.' is printed once');
        }
        $this->assertSame(['CERT-'.$y.'-000001', 'CERT-'.$y.'-000002', 'CERT-'.$y.'-000003'], DocumentSerial::orderBy('serial_seq')->pluck('serial_no')->all());

        // the next generation carries on from there, whoever it is for
        $html2 = $this->generate($t, [$a->id])->assertOk()->getContent();
        $this->assertStringContainsString(sprintf('CERT-%d-%06d', $y, 4), $html2);
        $this->assertSame(4, DocumentSerial::count());
        $this->assertSame(4, DocumentSerial::distinct()->count('serial_no'));
    }

    public function test_a_replay_shows_the_same_serials_and_mints_nothing(): void
    {
        $t = $this->template('Bonafide');
        $a = $this->student('Aamina');
        $b = $this->student('Bilal');
        $y = $this->year();

        $first = $this->generate($t, [$a->id, $b->id])->getContent();
        $this->generate($t, [$a->id])->assertOk();   // a later issue must not disturb the first one's numbers
        $log = DocumentGenerationLog::orderBy('id')->firstOrFail();

        $replay = $this->get(route('documents.certificates.replay', $log))->assertOk()->getContent();

        $this->assertStringContainsString(sprintf('CERT-%d-%06d', $y, 1), $replay);
        $this->assertStringContainsString(sprintf('CERT-%d-%06d', $y, 2), $replay);
        $this->assertStringNotContainsString(sprintf('CERT-%d-%06d', $y, 3), $replay);
        $this->assertSame(3, DocumentSerial::count(), 'a replay mints nothing');

        // twice more: still the same
        $this->get(route('documents.certificates.replay', $log))->assertSee(sprintf('CERT-%d-%06d', $y, 1));
        $this->assertSame(3, DocumentSerial::count());
        $this->assertStringContainsString(sprintf('CERT-%d-%06d', $y, 1), $first);
    }

    public function test_a_general_certificate_gets_one_serial_and_replays_it(): void
    {
        $t = $this->template('Notice', 'general', '<p>Serial {{serial_no}}</p>');

        $html = $this->post(route('documents.certificates.generate'), ['template_id' => $t->id])->assertOk()->getContent();
        $serial = sprintf('CERT-%d-%06d', $this->year(), 1);
        $this->assertStringContainsString('Serial '.$serial, $html);

        $this->get(route('documents.certificates.replay', DocumentGenerationLog::firstOrFail()))->assertSee('Serial '.$serial);
        $this->assertSame(1, DocumentSerial::count());
        $this->assertSame(0, DocumentSerial::firstOrFail()->holder_id);
    }

    public function test_a_history_row_from_before_serials_existed_gets_its_serial_on_first_replay_and_keeps_it(): void
    {
        $t = $this->template('Bonafide');
        $a = $this->student('Aamina');
        $log = DocumentGenerationLog::create([
            'document_type' => 'certificate', 'template_id' => $t->id, 'holder_type' => 'student', 'holder_ids' => [$a->id],
            'holder_count' => 1, 'generated_by' => auth()->id(), 'generated_at' => '2025-03-05 10:00:00',
        ]);

        $first = $this->get(route('documents.certificates.replay', $log))->assertOk()->getContent();
        $this->assertStringContainsString('CERT-2025-000001', $first, 'stamped with the year it was generated in');

        $this->assertStringContainsString('CERT-2025-000001', $this->get(route('documents.certificates.replay', $log))->getContent());
        $this->assertSame(1, DocumentSerial::count());

        // and this year's counter is its own sequence
        $this->generate($t, [$a->id])->assertSee(sprintf('CERT-%d-000001', $this->year()));
    }

    public function test_two_minters_never_hand_out_the_same_number(): void
    {
        $t = $this->template('Bonafide');
        $mk = fn () => DocumentGenerationLog::create(['document_type' => 'certificate', 'template_id' => $t->id, 'holder_type' => 'student', 'holder_ids' => [1, 2, 3], 'holder_count' => 3, 'generated_at' => now()]);

        $one = (new DocumentSerials)->forLog($mk(), [1, 2, 3]);
        $two = (new DocumentSerials)->forLog($mk(), [1, 2, 3]);

        $all = array_merge($one, $two);
        $this->assertCount(6, array_unique($all));
        $this->assertSame(range(1, 6), DocumentSerial::orderBy('serial_seq')->pluck('serial_seq')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(6, (int) DB::table('document_serial_counters')->where('serial_year', $this->year())->value('last_seq'));

        // the unique keys are the backstop: a duplicate insert is refused by the database itself
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('document_serials')->insert(['serial_no' => $one[1], 'serial_year' => $this->year(), 'serial_seq' => 99, 'generation_log_id' => 1, 'certificate_template_id' => $t->id, 'holder_type' => 'student', 'holder_id' => 77]);
    }

    public function test_a_template_without_the_placeholder_still_prints_its_serial_once_as_a_footer(): void
    {
        $without = $this->template('Plain', 'student', '<p>Hello {{name}}</p>');
        $with = $this->template('Marked', 'student', '<p>No. {{serial_no}} for {{name}}</p>');
        $a = $this->student('Aamina');
        $serial = sprintf('CERT-%d-%06d', $this->year(), 1);

        $this->assertSame(1, substr_count($this->generate($without, [$a->id])->getContent(), $serial));
        $this->assertSame(1, substr_count($this->generate($with, [$a->id])->getContent(), sprintf('CERT-%d-%06d', $this->year(), 2)), 'not printed twice');
    }

    public function test_the_preview_never_mints_a_serial(): void
    {
        $this->post(route('documents.certificateTemplates.preview'), [
            'name' => 'Preview', 'holder_type' => 'student', 'orientation' => 'landscape', 'body' => '<p>No. {{serial_no}}</p>',
        ])->assertOk()->assertSee(sprintf('CERT-%d-000001', $this->year()));

        $this->assertSame(0, DocumentSerial::count());
        $this->assertSame(0, DB::table('document_serial_counters')->count());
    }

    // ----------------------------------------------------------------- Task 3: bulk print + PDF

    public function test_the_certificate_pdf_is_a_real_pdf_with_one_page_per_certificate(): void
    {
        $t = $this->template('Bonafide');
        $ids = [$this->student('Aamina')->id, $this->student('Bilal')->id, $this->student('Chowdhury')->id];

        $response = $this->generate($t, $ids, '?format=pdf')->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(3, preg_match_all('#/Type\s*/Page\b#', $response->getContent()), 'three certificates, three pages, no blank trailing page');

        $log = DocumentGenerationLog::firstOrFail();
        $replay = $this->get(route('documents.certificates.replay', [$log, 'format' => 'pdf']))->assertOk();
        $this->assertStringContainsString('application/pdf', $replay->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $replay->getContent());
    }

    public function test_the_print_page_and_the_history_both_offer_a_pdf_download(): void
    {
        $t = $this->template('Bonafide');
        $a = $this->student('Aamina');

        $page = $this->generate($t, [$a->id])->assertOk()->getContent();
        $log = DocumentGenerationLog::firstOrFail();
        $pdfUrl = route('documents.certificates.replay', [$log, 'format' => 'pdf']);
        $this->assertStringContainsString('href="'.route('documents.certificates.replay', $log).'?format=pdf"', $page);
        $this->assertStringContainsString('Download PDF', $page);
        $this->assertStringContainsString('window.print()', $page);

        $this->assertStringContainsString('Download PDF', $this->get(route('documents.certificates.replay', $log))->getContent());
        $this->get(route('documents.certificates.index'))->assertOk()->assertSee(htmlspecialchars($pdfUrl, ENT_QUOTES), false);
    }

    public function test_the_id_card_print_page_history_and_replay_offer_a_pdf_download_too(): void
    {
        $card = \Modules\Documents\Models\IdCardTemplate::create(['name' => 'Card', 'holder_type' => 'student', 'background_color' => '#4f46e5', 'text_color' => '#ffffff', 'orientation' => 'portrait', 'is_active' => true]);
        $a = $this->student('Aamina');

        $page = $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'holder_ids' => [$a->id]])->assertOk()->getContent();
        $log = DocumentGenerationLog::firstOrFail();
        $this->assertStringContainsString('href="'.route('documents.idCards.replay', $log).'?format=pdf"', $page);

        $this->get(route('documents.idCards.replay', $log))->assertOk()->assertSee('Download PDF');
        $this->get(route('documents.idCards.index'))->assertOk()->assertSee(htmlspecialchars(route('documents.idCards.replay', [$log, 'format' => 'pdf']), ENT_QUOTES), false);
        $pdf = $this->get(route('documents.idCards.replay', [$log, 'format' => 'pdf']))->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_everyone_matching_is_capped_for_certificates_and_staff_too(): void
    {
        config(['documents.max_all' => 2]);
        $t = $this->template('Bonafide');
        foreach (['Aa', 'Bb', 'Cc', 'Dd'] as $n) {
            $this->student($n);
        }

        $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'all_matching' => '1'])->assertOk();
        $this->assertSame(2, DocumentGenerationLog::firstOrFail()->holder_count);
        $this->assertSame(2, DocumentSerial::count());

        // the same cap holds for ticked rows
        $ids = Student::orderBy('id')->pluck('id')->all();
        $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'holder_ids' => $ids])->assertSessionHasErrors('holder_ids');

        // and for staff
        $st = $this->template('Joining', 'staff');
        $this->staff(['first_name' => 'One']);
        $this->staff(['first_name' => 'Two']);
        $this->staff(['first_name' => 'Three']);
        $this->post(route('documents.certificates.generate'), ['template_id' => $st->id, 'all_matching' => '1'])->assertOk();
        $this->assertSame(2, DocumentGenerationLog::latest('id')->firstOrFail()->holder_count);
    }

    public function test_the_default_cap_is_five_hundred(): void
    {
        $this->assertSame(500, \Modules\Documents\Services\HolderPicker::cap());
    }

    public function test_everyone_matching_follows_the_class_filter_and_unprinted_only(): void
    {
        config(['documents.max_all' => 10]);
        $t = $this->template('Bonafide');
        $other = $this->template('Merit');
        $a = $this->student('Aa');
        $b = $this->student('Bb');
        $this->student('Cc');

        $this->generate($t, [$a->id])->assertOk();

        // "unprinted only" is per template: Aa has a Bonafide but still no Merit
        $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'all_matching' => '1', 'unprinted_only' => '1'])->assertOk();
        $this->assertSame(2, DocumentGenerationLog::latest('id')->first()->holder_count);
        $this->post(route('documents.certificates.generate'), ['template_id' => $other->id, 'all_matching' => '1', 'unprinted_only' => '1'])->assertOk();
        $this->assertSame(3, DocumentGenerationLog::latest('id')->first()->holder_count);

        // the picker's own "last printed" column agrees
        $this->get(route('documents.certificates.index', ['template_id' => $other->id, 'unprinted_only' => 1]))
            ->assertViewHas('holders', fn ($p) => $p->total() === 0);
        $this->get(route('documents.certificates.index', ['template_id' => $t->id, 'q' => 'Bb']))
            ->assertOk()->assertViewHas('printedAt', fn ($c) => $c->has($b->id));
    }

    public function test_an_empty_selection_is_refused_for_a_student_certificate_and_burns_no_serial(): void
    {
        $t = $this->template('Bonafide');

        $this->post(route('documents.certificates.generate'), ['template_id' => $t->id])->assertSessionHasErrors('holder_ids');
        $this->assertSame(0, DocumentGenerationLog::count());
        $this->assertSame(0, DocumentSerial::count());
    }

    public function test_one_certificate_per_page_and_a_very_long_bengali_name_is_made_to_fit(): void
    {
        $t = $this->template('Bonafide', 'student', '<p>This is to certify that <span class="holder">{{name}}</span> studied here.</p>');
        $long = $this->student('মোহাম্মদ আব্দুল্লাহ আল মামুন', 'চৌধুরী সিদ্দিকী ইসলামী খান বাহাদুর শিক্ষাবিদ');
        $short = $this->student('Rafi', 'Ali');

        $html = $this->generate($t, [$long->id, $short->id])->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, '<div class="cert '), 'one .cert (= one printed page) per holder');
        $this->assertStringContainsString('page-break-after:always', $html);
        $this->assertStringContainsString('<span class="holder xlong">', $html, 'the long name gets the smaller size');
        $this->assertStringContainsString('<span class="holder">Rafi Ali</span>', $html);
        $this->assertStringContainsString('height:209mm', $html, 'a landscape page is exactly one A4 sheet tall when printed');
    }

    public function test_a_long_letter_shrinks_instead_of_running_onto_a_second_page(): void
    {
        $body = '<p>'.str_repeat('The management has decided to record the following facts. ', 22).'{{name}}</p>';
        $t = CertificateTemplate::create(['name' => 'Long', 'holder_type' => 'student', 'body' => $body, 'orientation' => 'portrait', 'is_active' => true]);
        $a = $this->student('Aamina');

        $html = $this->generate($t, [$a->id])->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="body t[23]"/', $html);
        $this->assertStringContainsString('height:296mm', $html);
    }

    // ----------------------------------------------------------------- the ID card sheet

    private function cardTemplate(string $orientation, bool $back = false): \Modules\Documents\Models\IdCardTemplate
    {
        return \Modules\Documents\Models\IdCardTemplate::create([
            'name' => 'Card '.$orientation.($back ? ' back' : ''), 'holder_type' => 'student', 'background_color' => '#4f46e5', 'text_color' => '#ffffff',
            'orientation' => $orientation, 'is_active' => true, 'back_enabled' => $back, 'back_fields' => ['guardian_name'], 'back_note' => 'If found, return.',
        ]);
    }

    /** @return list<int> number of cards on each printed page */
    private function cardsPerPage(string $html): array
    {
        $pages = array_slice(explode('<div class="page', $html), 1);

        return array_map(fn ($p) => substr_count($p, 'class="idcard"') + substr_count($p, 'class="idcard-back"'), $pages);
    }

    public function test_portrait_cards_sit_three_across_and_never_straddle_a_page(): void
    {
        $card = $this->cardTemplate('portrait');
        $ids = [];
        foreach (range(1, 14) as $i) {
            $ids[] = $this->student('Pupil'.$i)->id;
        }

        $html = $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'holder_ids' => $ids])->assertOk()->getContent();

        $this->assertSame([6, 6, 2], $this->cardsPerPage($html), '14 portrait cards: 3 across x 2 down = 6 a page');
        $this->assertSame(14 * 4, substr_count($html, 'class="cm '), 'crop marks on all four corners of every card');
        $this->assertSame(1, substr_count($html, 'class="page is-last"'), 'only the final page lets go of the page break');
        $this->assertStringContainsString('@page{size:A4portrait;margin:6mm}', $this->compact($html), 'the browser prints A4 portrait with 6mm margins');
        $this->assertStringContainsString('width:57mm;height:130mm', $this->compact($html));
    }

    public function test_landscape_cards_sit_two_across_with_their_backs_next_to_them(): void
    {
        $card = $this->cardTemplate('landscape', true);
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->student('Pupil'.$i)->id;
        }

        $html = $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'holder_ids' => $ids])->assertOk()->getContent();

        // 5 fronts + 5 backs = 10 cards, 2 across x 2 down = 4 a page -> 4, 4, 2; each back follows its front,
        // and as the page holds an even number a front is never parted from its back by a page break
        $this->assertSame([4, 4, 2], $this->cardsPerPage($html));
        $this->assertSame(5, substr_count($html, 'class="idcard"'));
        $this->assertSame(5, substr_count($html, 'class="idcard-back"'));
        $this->assertSame(10 * 4, substr_count($html, 'class="cm '));
        $this->assertSame(1, preg_match('/class="idcard">.*?class="idcard-back"/s', $html));
        $this->assertStringContainsString('width:88mm;height:125mm', $this->compact($html));
    }

    public function test_the_card_sheet_pdf_is_a_portrait_pdf_with_one_page_per_sheet(): void
    {
        $card = $this->cardTemplate('landscape', true);
        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = $this->student('Pupil'.$i)->id;
        }

        $response = $this->post(route('documents.idCards.generate').'?format=pdf', ['template_id' => $card->id, 'holder_ids' => $ids])->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // 3 fronts + 3 backs = 6 cards, 4 a sheet -> two sheets
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $response->getContent()));
    }

    private function compact(string $html): string
    {
        return preg_replace('/\s+/', '', $html);
    }
}
