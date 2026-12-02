<?php

namespace Modules\Printing\Tests\Feature;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\ClassSection;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Access\Enums\Role;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Tests\Support\FeesFixtures;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\Foundation\Services\SettingService;
use Modules\HumanResource\Models\Staff;
use Modules\Printing\Services\SheetService;
use Modules\Settings\Models\Holiday;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

/**
 * The list-style Printing documents (lang group p2): student list, attendance register, class and
 * teacher routines, fee due notices, staff directory. Every fixture is built here through the real
 * services - no seeders.
 */
class ListPrintsTest extends TestCase
{
    use FeesFixtures;
    use RefreshDatabase;

    /** A month whose weekdays are known: 1 March 2026 is a Sunday, so the 6th is a Friday. */
    private const MONTH = '2026-03';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    // ---------------------------------------------------------------- helpers

    private function pupil(string $first, array $over = []): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $first] + $over + $this->classAndSection());
    }

    /** A second section of the fixture class, with both sections attached to the class. */
    private function sectionB(): Section
    {
        $cs = $this->classAndSection();
        $b = Section::firstOrCreate(['name' => 'B'], ['is_active' => true]);
        ClassSection::firstOrCreate(['class_id' => $cs['class_id'], 'section_id' => $cs['section_id']]);
        ClassSection::firstOrCreate(['class_id' => $cs['class_id'], 'section_id' => $b->id]);

        return $b;
    }

    private function teacher(string $name, array $over = []): Staff
    {
        static $n = 0;
        $n++;
        $user = User::create(['name' => $name, 'username' => 'teacher-x'.$n, 'password' => bcrypt('x'), 'is_active' => true]);
        $user->assignRole(Role::Teacher->value);

        return Staff::create($over + ['user_id' => $user->id, 'full_name' => $name, 'staff_no' => 'T-'.$n, 'is_active' => true]);
    }

    private function period(string $name, int $position, bool $break = false): ClassPeriod
    {
        return ClassPeriod::create([
            'name' => $name, 'start_time' => sprintf('%02d:00', 8 + $position), 'end_time' => sprintf('%02d:45', 8 + $position),
            'position' => $position, 'is_break' => $break, 'is_active' => true,
        ]);
    }

    private function lesson(int $sectionId, ClassPeriod $period, string $subject, ?Staff $teacher, string $day = 'sunday'): TimetableEntry
    {
        return TimetableEntry::create([
            'class_id' => $this->classAndSection()['class_id'], 'section_id' => $sectionId, 'day' => $day,
            'class_period_id' => $period->id, 'subject_id' => Subject::firstOrCreate(['name' => $subject], ['is_active' => true])->id,
            'teacher_id' => $teacher?->id,
        ]);
    }

    private function assertPdf($response): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** How many printed pages a sheet holds. */
    private function pages(string $html): int
    {
        return preg_match_all('/<div class="page[ "]/', $html);
    }

    // ------------------------------------------------------------------ pages

    public function test_every_picker_page_renders_with_its_print_and_pdf_buttons(): void
    {
        $cs = $this->classAndSection();
        $this->pupil('Nusrat');

        foreach (['roster', 'attendance_sheet', 'class_routine', 'teacher_routine', 'staff_directory'] as $name) {
            $this->get(route('printing.'.$name))->assertOk()
                ->assertSee('Generate &amp; Print', false)->assertSee('Download PDF')
                ->assertSee(route('printing.'.$name.'.generate').'?format=pdf', false);
        }

        $this->get(route('printing.due_notices'))->assertOk()->assertSee('Pick a class');
        $this->get(route('printing.due_notices', ['class_id' => $cs['class_id'], 'section_id' => $cs['section_id']]))
            ->assertOk()->assertSee('Nusrat')->assertSee('Print all who owe')->assertSee('Print selected');
    }

    public function test_the_print_page_offers_print_and_download_pdf(): void
    {
        $cs = $this->classAndSection();
        $this->pupil('Nusrat');

        $this->post(route('printing.roster.generate'), $cs + ['columns' => ['name']])
            ->assertOk()
            ->assertSee('window.print()', false)
            ->assertSee('Download PDF')
            // The PDF button re-posts exactly what was posted.
            ->assertSee(route('printing.roster.generate').'?format=pdf', false)
            ->assertSee('name="columns[0]" value="name"', false);
    }

    public function test_lang_files_have_the_same_keys_in_all_three_languages(): void
    {
        $flat = function (array $a, string $p = '') use (&$flat): array {
            $o = [];
            foreach ($a as $k => $v) {
                $o = is_array($v) ? $o + $flat($v, $p.$k.'.') : $o + [$p.$k => $v];
            }

            return $o;
        };

        $en = $flat(require lang_path('en/p2.php'));
        foreach (['bn', 'ar'] as $locale) {
            $other = $flat(require lang_path($locale.'/p2.php'));
            $this->assertSame(array_keys($en), array_keys($other), "p2 keys differ in {$locale}");
            $this->assertNotContains('', $other, "{$locale} has an empty string");
            $this->assertNotSame($en['roster_title'], $other['roster_title'], "{$locale} was not translated");
        }
    }

    // ----------------------------------------------------------------- roster

    public function test_the_roster_lists_students_with_the_columns_ticked_and_a_serial_no(): void
    {
        $cs = $this->classAndSection();
        $this->pupil('Aisha', ['last_name' => 'Rahman', 'roll_no' => 1, 'admission_no' => 5001, 'guardian_name' => 'Karim Rahman', 'guardian_mobile' => '01711000111', 'date_of_birth' => '2012-05-04']);
        $this->pupil('Bilal', ['roll_no' => 2, 'admission_no' => 5002]);

        $html = $this->post(route('printing.roster.generate'), $cs + ['columns' => ['serial', 'roll', 'name', 'guardian_name', 'guardian_phone']])
            ->assertOk()
            ->assertSee('Aisha Rahman')->assertSee('Bilal')->assertSee('Karim Rahman')->assertSee('01711000111')
            ->assertSee('Guardian phone')
            // Columns the user did not tick are not printed.
            ->assertDontSee('Admission no.')->assertDontSee('Date of birth')->assertDontSee('04 May 2012')
            ->getContent();

        $this->assertSame(1, $this->pages($html));

        // Ticking date of birth and admission no. adds them.
        $this->post(route('printing.roster.generate'), $cs + ['columns' => ['name', 'admission_no', 'dob']])
            ->assertSee('Admission no.')->assertSee('5001')->assertSee('04 May 2012');
    }

    public function test_the_roster_can_print_every_section_of_the_class_one_page_each(): void
    {
        $cs = $this->classAndSection();
        $b = $this->sectionB();
        $this->pupil('Aisha');
        $this->pupil('Zubair', ['class_id' => $cs['class_id'], 'section_id' => $b->id]);

        $html = $this->post(route('printing.roster.generate'), ['class_id' => $cs['class_id'], 'all_sections' => 1, 'columns' => ['name']])
            ->assertOk()->assertSee('Aisha')->assertSee('Zubair')->getContent();

        $this->assertSame(2, $this->pages($html));
        $this->assertStringContainsString('Section A', $html);
        $this->assertStringContainsString('Section B', $html);

        // One section only: just that section's student.
        $this->post(route('printing.roster.generate'), $cs + ['columns' => ['name']])
            ->assertSee('Aisha')->assertDontSee('Zubair');
    }

    public function test_the_roster_validates_its_form(): void
    {
        $cs = $this->classAndSection();

        $this->post(route('printing.roster.generate'), $cs)->assertSessionHasErrors('columns');
        $this->post(route('printing.roster.generate'), $cs + ['columns' => ['salary']])->assertSessionHasErrors('columns.0');
        $this->post(route('printing.roster.generate'), ['class_id' => $cs['class_id'], 'columns' => ['name']])->assertSessionHasErrors('section_id');
        $this->post(route('printing.roster.generate'), ['class_id' => 999999, 'section_id' => 1, 'columns' => ['name']])->assertSessionHasErrors('class_id');
    }

    public function test_the_roster_uses_a_multibyte_safe_initial_when_there_is_no_photo(): void
    {
        $cs = $this->classAndSection();
        $this->pupil('রিফাত');

        $html = $this->post(route('printing.roster.generate'), $cs + ['columns' => ['name', 'photo']])
            ->assertOk()->assertSee('রিফাত')->getContent();

        $this->assertStringContainsString('>র</span>', $html);
        $this->assertStringNotContainsString("\u{FFFD}", $html);
    }

    public function test_the_roster_pdf_is_a_real_pdf_including_bengali_names(): void
    {
        $cs = $this->classAndSection();
        $this->pupil('রিফাত', ['last_name' => 'আহমেদ ফেরদৌস সুলতানা খানম চৌধুরী', 'guardian_name' => 'আব্দুর রহমান']);
        $this->pupil('Aisha');

        $this->assertPdf($this->post(route('printing.roster.generate').'?format=pdf', $cs + ['columns' => ['serial', 'name', 'guardian_name']]));
        $this->assertPdf($this->withSession(['locale' => 'bn'])->post(route('printing.roster.generate').'?format=pdf', $cs + ['columns' => ['serial', 'name', 'photo']]));
        $this->assertPdf($this->withSession(['locale' => 'ar'])->post(route('printing.roster.generate').'?format=pdf', $cs + ['columns' => ['serial', 'name']]));
    }

    public function test_the_roster_makes_few_queries_however_many_students(): void
    {
        $cs = $this->classAndSection();
        foreach (range(1, 30) as $i) {
            $this->pupil('Pupil'.$i, ['guardian_name' => 'Guardian '.$i, 'guardian_mobile' => '0171100'.sprintf('%04d', $i)]);
        }

        \DB::flushQueryLog();
        \DB::enableQueryLog();
        app(SheetService::class)->roster($cs['class_id'], $cs['section_id']);
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertLessThan(15, $queries, "roster ran {$queries} queries for 30 students");
    }

    // ------------------------------------------------------- attendance sheet

    private function register(array $over = []): array
    {
        return $over + $this->classAndSection() + ['month' => self::MONTH, 'mode' => 'filled'];
    }

    private function mark(Student $s, string $date, string $status): void
    {
        $cs = $this->classAndSection();
        StudentAttendance::create($cs + [
            'student_id' => $s->id, 'academic_year_id' => Context::academicYearId(), 'date' => $date, 'status' => $status,
        ]);
    }

    public function test_the_register_shades_weekends_and_holidays_and_shows_p_and_a(): void
    {
        $aisha = $this->pupil('Aisha', ['roll_no' => 1]);
        $bilal = $this->pupil('Bilal', ['roll_no' => 2]);

        Holiday::create(['title' => 'Victory Day', 'from_date' => '2026-03-10', 'to_date' => '2026-03-11']);

        // Aisha: present Mon 2nd + Tue 3rd + Wed 4th, absent Thu 5th. Bilal: absent Mon 2nd, late Tue 3rd.
        foreach (['2026-03-02', '2026-03-03', '2026-03-04'] as $d) {
            $this->mark($aisha, $d, 'P');
        }
        $this->mark($aisha, '2026-03-05', 'A');
        $this->mark($bilal, '2026-03-02', 'A');
        $this->mark($bilal, '2026-03-03', 'L');

        $response = $this->post(route('printing.attendance_sheet.generate'), $this->register())->assertOk();
        $html = $response->getContent();

        // Friday is the default weekly holiday: every Friday of the month is shaded, other days are not.
        foreach ([6, 13, 20, 27] as $friday) {
            $this->assertStringContainsString('<th class="wk">'.$friday.'</th>', $html);
        }
        $this->assertStringContainsString('<th class="">2</th>', $html);

        // The holiday list shades its whole date range, and names the day.
        $this->assertStringContainsString('<th class="ho">10</th>', $html);
        $this->assertStringContainsString('<th class="ho">11</th>', $html);
        $this->assertStringContainsString('Victory Day', $html);

        // P and A come from the records.
        $this->assertSame(1, preg_match('/<td class=" code-A">A<\/td>/', $html));
        $this->assertGreaterThanOrEqual(2, preg_match_all('/<td class=" code-P">P<\/td>/', $html));
        $this->assertSame(1, preg_match('/<td class=" code-L">L<\/td>/', $html));

        // Totals: Aisha 3 present / 1 absent = 75%; Bilal (late counts as present) 1 / 1 = 50%.
        $rows = $response->viewData('rows');
        $this->assertSame([3, 1, 75.0], [$rows[0]['present'], $rows[0]['absent'], $rows[0]['percent']]);
        $this->assertSame([1, 1, 50.0], [$rows[1]['present'], $rows[1]['absent'], $rows[1]['percent']]);
        $this->assertSame(31 - 4 - 2, $response->viewData('working_days'));
    }

    public function test_the_register_follows_the_weekly_holidays_set_in_settings(): void
    {
        $this->pupil('Aisha');
        app(SettingService::class)->set('weekend_days', ['friday', 'saturday'], 'json', 'localization');

        $html = $this->post(route('printing.attendance_sheet.generate'), $this->register(['mode' => 'blank']))->assertOk()->getContent();

        foreach ([6, 7, 13, 14] as $day) {
            $this->assertStringContainsString('<th class="wk">'.$day.'</th>', $html);
        }
        $this->assertStringContainsString('<th class="">8</th>', $html);
    }

    public function test_a_blank_register_has_empty_cells_and_no_marks_from_the_records(): void
    {
        $aisha = $this->pupil('Aisha');
        $this->mark($aisha, '2026-03-02', 'A');

        $response = $this->post(route('printing.attendance_sheet.generate'), $this->register(['mode' => 'blank']))->assertOk();

        $html = $response->getContent();
        $this->assertStringContainsString('Aisha', $html);
        $this->assertStringContainsString('Blank register', $html);
        $this->assertSame(0, preg_match('/<td class="[^"]*code-[A-Z]/', $html), 'a blank register must not print recorded marks');
        $this->assertSame(0, $response->viewData('rows')[0]['absent']);
    }

    public function test_the_register_ignores_other_months_and_subject_wise_rows(): void
    {
        $aisha = $this->pupil('Aisha');
        $this->mark($aisha, '2026-02-27', 'A');                        // another month
        $cs = $this->classAndSection();
        StudentAttendance::create($cs + [                               // a subject-wise mark, not the daily register
            'student_id' => $aisha->id, 'academic_year_id' => Context::academicYearId(), 'date' => '2026-03-03', 'status' => 'A',
            'subject_id' => Subject::create(['name' => 'Math', 'is_active' => true])->id,
        ]);

        $rows = $this->post(route('printing.attendance_sheet.generate'), $this->register())->assertOk()->viewData('rows');

        $this->assertSame(0, $rows[0]['absent']);
        $this->assertNull($rows[0]['percent']);
    }

    public function test_the_register_validates_the_month_and_mode(): void
    {
        $this->post(route('printing.attendance_sheet.generate'), $this->register(['month' => 'March']))->assertSessionHasErrors('month');
        $this->post(route('printing.attendance_sheet.generate'), $this->register(['month' => '1999-12']))->assertSessionHasErrors('month');
        $this->post(route('printing.attendance_sheet.generate'), $this->register(['mode' => 'fancy']))->assertSessionHasErrors('mode');
        $this->post(route('printing.attendance_sheet.generate'), ['month' => self::MONTH, 'mode' => 'blank'])->assertSessionHasErrors(['class_id', 'section_id']);
    }

    public function test_the_register_pdf_is_landscape(): void
    {
        $aisha = $this->pupil('Aisha');
        $this->mark($aisha, '2026-03-02', 'P');

        $response = $this->post(route('printing.attendance_sheet.generate').'?format=pdf', $this->register());
        $this->assertPdf($response);
        // The first page object is wider than tall: /MediaBox [0 0 841.89 595.28].
        $this->assertMatchesRegularExpression('/MediaBox\s*\[\s*0\s+0\s+8\d\d(\.\d+)?\s+5\d\d(\.\d+)?\s*\]/', $response->getContent());

        $this->assertPdf($this->post(route('printing.attendance_sheet.generate').'?format=pdf', $this->register(['mode' => 'blank'])));
    }

    // -------------------------------------------------------------- routines

    public function test_the_class_routine_shows_the_weekly_grid(): void
    {
        $cs = $this->classAndSection();
        $mr = $this->teacher('Mr Karim');
        $p1 = $this->period('Period 1', 1);
        $this->period('Tiffin', 2, true);
        $this->lesson($cs['section_id'], $p1, 'Mathematics', $mr);
        $this->lesson($cs['section_id'], $p1, 'English', $mr, 'monday');

        $html = $this->post(route('printing.class_routine.generate'), $cs)->assertOk()
            ->assertSee('Mathematics')->assertSee('English')->assertSee('Mr Karim')
            ->assertSee('Period 1')->assertSee('09:00 – 09:45')->assertSee('Break')
            ->assertSee('Sunday')->assertSee('Thursday')
            // Friday is the weekly holiday, so it is not a column.
            ->assertDontSee('Friday')
            ->getContent();

        $this->assertSame(1, $this->pages($html));
    }

    public function test_all_sections_of_a_class_print_one_page_each(): void
    {
        $cs = $this->classAndSection();
        $b = $this->sectionB();
        $p1 = $this->period('Period 1', 1);
        $this->lesson($cs['section_id'], $p1, 'Mathematics', null);
        $this->lesson($b->id, $p1, 'Physics', null);

        $html = $this->post(route('printing.class_routine.generate'), ['class_id' => $cs['class_id'], 'all_sections' => 1])
            ->assertOk()->assertSee('Mathematics')->assertSee('Physics')->getContent();

        $this->assertSame(2, $this->pages($html));
        $this->assertStringContainsString('Section A', $html);
        $this->assertStringContainsString('Section B', $html);

        // A single section prints just its own routine.
        $single = $this->post(route('printing.class_routine.generate'), $cs)->assertSee('Mathematics')->assertDontSee('Physics')->getContent();
        $this->assertSame(1, $this->pages($single));
    }

    public function test_the_class_routine_validates_and_produces_a_pdf(): void
    {
        $cs = $this->classAndSection();
        $this->lesson($cs['section_id'], $this->period('Period 1', 1), 'Mathematics', null);

        $this->post(route('printing.class_routine.generate'), ['class_id' => $cs['class_id']])->assertSessionHasErrors('section_id');
        $this->assertPdf($this->post(route('printing.class_routine.generate').'?format=pdf', $cs));
        $this->assertPdf($this->withSession(['locale' => 'bn'])->post(route('printing.class_routine.generate').'?format=pdf', ['class_id' => $cs['class_id'], 'all_sections' => 1]));
    }

    public function test_the_teacher_routine_shows_only_that_teachers_periods(): void
    {
        $cs = $this->classAndSection();
        $karim = $this->teacher('Mr Karim');
        $rina = $this->teacher('Mrs Rina');
        $p1 = $this->period('Period 1', 1);
        $p2 = $this->period('Period 2', 2);
        $this->lesson($cs['section_id'], $p1, 'Mathematics', $karim);
        $this->lesson($cs['section_id'], $p2, 'Biology', $rina);

        $html = $this->post(route('printing.teacher_routine.generate'), ['staff_id' => $karim->id])->assertOk()
            ->assertSee('Mr Karim')->assertSee('Mathematics')->assertSee('Test Class - A')
            ->assertDontSee('Biology')->assertDontSee('Mrs Rina')
            ->getContent();

        $this->assertSame(1, $this->pages($html));
    }

    public function test_all_teachers_print_one_page_each_and_skip_teachers_with_no_periods(): void
    {
        $cs = $this->classAndSection();
        $karim = $this->teacher('Mr Karim');
        $rina = $this->teacher('Mrs Rina');
        $idle = $this->teacher('Mr Idle');
        $p1 = $this->period('Period 1', 1);
        $this->lesson($cs['section_id'], $p1, 'Mathematics', $karim);
        $this->lesson($cs['section_id'], $p1, 'Biology', $rina, 'monday');

        $html = $this->post(route('printing.teacher_routine.generate'), ['all_teachers' => 1])->assertOk()
            ->assertSee('Mr Karim')->assertSee('Mrs Rina')->assertDontSee('Mr Idle')->getContent();

        $this->assertSame(2, $this->pages($html));

        // Picking the idle teacher by hand still prints their (empty) page, with a note.
        $this->post(route('printing.teacher_routine.generate'), ['staff_id' => $idle->id])
            ->assertOk()->assertSee('Mr Idle')->assertSee('no periods in the timetable');

        $this->post(route('printing.teacher_routine.generate'), [])->assertSessionHasErrors('staff_id');
        $this->assertPdf($this->post(route('printing.teacher_routine.generate').'?format=pdf', ['all_teachers' => 1]));
    }

    public function test_the_teacher_picker_lists_teachers_only(): void
    {
        $this->teacher('Mr Karim', ['staff_no' => 'T-100']);

        $this->get(route('printing.teacher_routine'))->assertOk()
            ->assertViewHas('teachers', fn ($t) => in_array('Mr Karim (T-100)', $t, true));
    }

    // ------------------------------------------------------------ due notices

    /** Aisha owes 600 on a 1000 fee, Bilal has paid in full, Chowdhury was never charged. */
    private function debtors(): array
    {
        $aisha = $this->pupil('Aisha', ['last_name' => 'Debtor', 'roll_no' => 1, 'guardian_name' => 'Karim Debtor']);
        $bilal = $this->pupil('Bilal', ['last_name' => 'Settled', 'roll_no' => 2]);
        $chow = $this->pupil('Chowdhury', ['last_name' => 'Free', 'roll_no' => 3]);

        $fee = $this->master(1000);
        $svc = app(FeeService::class);
        $this->pay($svc->assignToStudent($fee, $aisha->id), 400);
        $this->pay($svc->assignToStudent($fee, $bilal->id), 1000);

        return [$aisha, $bilal, $chow];
    }

    public function test_due_notices_include_only_students_who_owe_money(): void
    {
        [$aisha, $bilal, $chow] = $this->debtors();
        $cs = $this->classAndSection();

        $response = $this->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 1])->assertOk();
        $html = $response->getContent();

        $response->assertSee('Aisha Debtor')->assertSee('Karim Debtor')
            ->assertDontSee('Bilal Settled')->assertDontSee('Chowdhury Free');
        $this->assertSame(1, $this->pages($html));
        $this->assertCount(1, $response->viewData('notices'));

        // Itemised: fee, amount, discount, paid, due - and the total agrees with the fees ledger.
        $ledger = app(FeeService::class)->studentLedger($aisha->id);
        $this->assertEquals(600.0, $ledger[0]['balance']['due']);
        foreach (['1,000.00', '400.00', '600.00'] as $figure) {
            $this->assertStringContainsString($figure, $html);
        }
        $this->assertStringContainsString('Total due', $html);
        $this->assertStringContainsString('Dear Karim Debtor', $html);
        $this->assertSame(600.0, $response->viewData('notices')[0]['total_due']);
    }

    public function test_ticked_students_who_owe_nothing_are_skipped(): void
    {
        [$aisha, $bilal, $chow] = $this->debtors();

        $response = $this->post(route('printing.due_notices.generate'), ['holder_ids' => [$aisha->id, $bilal->id, $chow->id], 'layout' => 1])->assertOk();

        $response->assertSee('Aisha Debtor')->assertDontSee('Bilal Settled')->assertDontSee('Chowdhury Free');
        $this->assertCount(1, $response->viewData('notices'));

        // Only the ones nobody owes anything -> a polite empty page, not an error.
        $this->post(route('printing.due_notices.generate'), ['holder_ids' => [$bilal->id], 'layout' => 1])
            ->assertOk()->assertSee('owes anything');
    }

    public function test_the_minimum_due_filter_and_the_whole_class_scope(): void
    {
        [$aisha] = $this->debtors();
        $cs = $this->classAndSection();

        $this->post(route('printing.due_notices.generate'), ['all' => 1, 'class_id' => $cs['class_id'], 'min_due' => 600, 'layout' => 1])
            ->assertOk()->assertSee('Aisha Debtor');
        $this->post(route('printing.due_notices.generate'), ['all' => 1, 'class_id' => $cs['class_id'], 'min_due' => 600.01, 'layout' => 1])
            ->assertOk()->assertDontSee('Aisha Debtor')->assertSee('owes anything');

        // No class at all = every class.
        $this->post(route('printing.due_notices.generate'), ['all' => 1, 'layout' => 1])->assertOk()->assertSee('Aisha Debtor');
    }

    public function test_three_notices_share_a_page_and_the_due_by_date_is_printed(): void
    {
        $cs = $this->classAndSection();
        $fee = $this->master(500);
        foreach (['Anika', 'Bashir', 'Cyrus', 'Dilara'] as $i => $name) {
            $s = $this->pupil($name, ['roll_no' => $i + 1]);
            app(FeeService::class)->assignToStudent($fee, $s->id);
        }
        $dueBy = now()->addDays(10);

        $html = $this->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 3, 'due_by' => $dueBy->toDateString()])
            ->assertOk()->getContent();

        // Four notices at three to a page = two pages; one per page = four.
        $this->assertSame(2, $this->pages($html));
        $this->assertSame(4, preg_match_all('/<div class="notice t3">/', $html));
        $this->assertStringContainsString($dueBy->format('d M Y'), $html);

        $single = $this->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 1])->getContent();
        $this->assertSame(4, $this->pages($single));
        // No date picked = a blank line to write on.
        $this->assertStringContainsString('class="blank"', $single);
    }

    public function test_a_compact_notice_folds_extra_fee_lines_into_one_row(): void
    {
        $s = $this->pupil('Aisha');
        foreach (range(1, 6) as $i) {
            app(FeeService::class)->assignToStudent($this->master(100 * $i), $s->id);
        }

        $notice = app(SheetService::class)->dueNotices([$s->id], null, null, 0.0, 4)['notices'][0];

        $this->assertCount(4, $notice['lines']);
        $this->assertSame('Other fees (3)', $notice['lines'][3]['fee']);
        $this->assertSame(2100.0, $notice['total_due']);
        $this->assertSame(1500.0, $notice['lines'][3]['due']);
    }

    public function test_due_notices_never_write_anything(): void
    {
        [$aisha] = $this->debtors();
        $cs = $this->classAndSection();

        $before = [FeePayment::withTrashed()->count(), FeeAssignment::withTrashed()->count(), FeeAssignment::first()->updated_at->toDateTimeString(), FeePayment::sum('amount')];
        $this->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 1])->assertOk();
        $this->assertPdf($this->post(route('printing.due_notices.generate').'?format=pdf', $cs + ['all' => 1, 'layout' => 3]));
        $after = [FeePayment::withTrashed()->count(), FeeAssignment::withTrashed()->count(), FeeAssignment::first()->updated_at->toDateTimeString(), FeePayment::sum('amount')];

        $this->assertEquals($before, $after);
    }

    public function test_due_notices_are_capped_at_300_and_use_few_queries(): void
    {
        $cs = $this->classAndSection();
        $fee = $this->master(100);
        $svc = app(FeeService::class);

        // 305 students who all owe: bulk-insert the students' records cheaply by admitting once and cloning rows.
        $first = $this->pupil('Template');
        $svc->assignToStudent($fee, $first->id);
        $now = now();
        $year = Context::academicYearId();
        $studentRows = $recordRows = [];
        $userRows = [];
        foreach (range(1, 304) as $i) {
            $userRows[] = ['name' => 'Bulk'.$i, 'username' => 'bulk-user-'.$i, 'password' => 'x', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
        \DB::table('users')->insert($userRows);
        $userIds = \DB::table('users')->where('username', 'like', 'bulk-user-%')->orderBy('id')->pluck('id');
        foreach ($userIds as $n => $uid) {
            $i = $n + 1;
            $studentRows[] = ['user_id' => $uid, 'first_name' => 'Bulk'.$i, 'full_name' => 'Bulk'.$i, 'admission_no' => 9000 + $i, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
        \DB::table('students')->insert($studentRows);
        $ids = \DB::table('students')->where('admission_no', '>=', 9001)->pluck('id');
        foreach ($ids as $n => $id) {
            $recordRows[] = ['student_id' => $id, 'class_id' => $cs['class_id'], 'section_id' => $cs['section_id'], 'academic_year_id' => $year, 'roll_no' => 100 + $n, 'is_default' => 1, 'is_promote' => 0, 'is_graduate' => 0, 'created_at' => $now, 'updated_at' => $now];
        }
        \DB::table('student_records')->insert($recordRows);
        $assignRows = $ids->map(fn ($id) => ['fee_master_id' => $fee->id, 'student_id' => $id, 'academic_year_id' => $year, 'status' => 'unpaid', 'created_at' => $now, 'updated_at' => $now])->all();
        \DB::table('fee_assignments')->insert($assignRows);

        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $data = app(SheetService::class)->dueNotices(null, $cs['class_id'], null);
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertCount(300, $data['notices']);
        $this->assertTrue($data['truncated']);
        $this->assertLessThan(60, $queries, "{$queries} queries for 300 notices");

        // The cap is also on the tick-list.
        $this->post(route('printing.due_notices.generate'), ['holder_ids' => range(1, 301), 'layout' => 1])->assertSessionHasErrors('holder_ids');
    }

    public function test_the_due_notice_picker_shows_what_each_student_owes_and_is_paginated(): void
    {
        [$aisha] = $this->debtors();
        $cs = $this->classAndSection();

        $this->get(route('printing.due_notices', $cs))->assertOk()
            ->assertSee('Aisha Debtor')->assertSee('600.00')
            ->assertViewHas('dues', fn ($d) => round($d[$aisha->id], 2) === 600.0);

        foreach (range(1, 12) as $i) {
            $this->pupil(sprintf('Extra%02d', $i));
        }
        $this->get(route('printing.due_notices', $cs + ['per_page' => 10, 'page' => 2]))->assertOk()
            ->assertViewHas('records', fn ($p) => $p->total() === 15 && $p->currentPage() === 2 && $p->count() === 5)
            ->assertSee('Showing 11–15 of 15');
    }

    public function test_due_notices_validate_their_options(): void
    {
        [$aisha] = $this->debtors();
        $base = ['holder_ids' => [$aisha->id], 'layout' => 1];

        $this->post(route('printing.due_notices.generate'), ['layout' => 1])->assertSessionHasErrors('holder_ids');
        $this->post(route('printing.due_notices.generate'), $base + ['due_by' => now()->subDay()->toDateString()])->assertSessionHasErrors('due_by');
        $this->post(route('printing.due_notices.generate'), $base + ['due_by' => now()->addYears(5)->toDateString()])->assertSessionHasErrors('due_by');
        $this->post(route('printing.due_notices.generate'), $base + ['min_due' => -1])->assertSessionHasErrors('min_due');
        $this->post(route('printing.due_notices.generate'), $base + ['min_due' => 1e12])->assertSessionHasErrors('min_due');
        $this->post(route('printing.due_notices.generate'), ['holder_ids' => [$aisha->id], 'layout' => 2])->assertSessionHasErrors('layout');
    }

    public function test_due_notices_render_in_bengali_and_arabic_as_pdf(): void
    {
        $this->debtors();
        $cs = $this->classAndSection();
        $this->pupil('রিফাত', ['last_name' => 'চৌধুরী', 'guardian_name' => 'আব্দুর রহমান']);
        $this->pupil('محمد', ['last_name' => 'الأحمد']);
        $svc = app(FeeService::class);
        $fee = $this->master(700);
        foreach (Student::whereIn('first_name', ['রিফাত', 'محمد'])->get() as $s) {
            $svc->assignToStudent($fee, $s->id);
        }

        $bn = $this->withSession(['locale' => 'bn'])->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 1])
            ->assertOk()->assertSee('বকেয়া ফি নোটিশ')->assertSee('প্রিয় আব্দুর রহমান,')->assertSee('রিফাত চৌধুরী');
        $this->assertStringContainsString('dir="ltr"', $bn->getContent());
        // The date's month is written in the current language, not English.
        $this->assertStringNotContainsString(now()->format('d M Y'), $bn->getContent());

        $ar = $this->withSession(['locale' => 'ar'])->post(route('printing.due_notices.generate'), $cs + ['all' => 1, 'layout' => 3])
            ->assertOk()->assertSee('إشعار بالرسوم المستحقة');
        $this->assertStringContainsString('dir="rtl"', $ar->getContent());

        $this->assertPdf($this->withSession(['locale' => 'bn'])->post(route('printing.due_notices.generate').'?format=pdf', $cs + ['all' => 1, 'layout' => 1]));
        $this->assertPdf($this->withSession(['locale' => 'ar'])->post(route('printing.due_notices.generate').'?format=pdf', $cs + ['all' => 1, 'layout' => 3]));
    }

    // -------------------------------------------------------- staff directory

    public function test_the_staff_directory_filters_by_department_and_designation(): void
    {
        $teaching = Department::create(['name' => 'Teaching', 'is_active' => true]);
        $admin = Department::create(['name' => 'Administration', 'is_active' => true]);
        $head = Designation::create(['title' => 'Head Teacher', 'is_active' => true]);
        $clerk = Designation::create(['title' => 'Clerk', 'is_active' => true]);

        $this->teacher('Mr Karim', ['department_id' => $teaching->id, 'designation_id' => $head->id, 'mobile' => '01711222333', 'date_of_joining' => '2019-02-03']);
        $this->teacher('Mrs Rina', ['department_id' => $teaching->id, 'designation_id' => $clerk->id]);
        $this->teacher('Mr Office', ['department_id' => $admin->id, 'designation_id' => $clerk->id]);
        $this->teacher('Mr Gone', ['department_id' => $teaching->id, 'is_active' => false]);

        $all = $this->post(route('printing.staff_directory.generate'), [])->assertOk()
            ->assertSee('Mr Karim')->assertSee('Mrs Rina')->assertSee('Mr Office')->assertDontSee('Mr Gone')
            ->assertSee('01711222333')->assertSee('03 Feb 2019')->assertSee('Head Teacher')->assertSee('Staff no.');
        $this->assertCount(3, $all->viewData('rows'));

        $this->post(route('printing.staff_directory.generate'), ['department_id' => $teaching->id])
            ->assertSee('Mr Karim')->assertSee('Mrs Rina')->assertDontSee('Mr Office')->assertSee('Teaching');

        $this->post(route('printing.staff_directory.generate'), ['department_id' => $teaching->id, 'designation_id' => $clerk->id])
            ->assertSee('Mrs Rina')->assertDontSee('Mr Karim');

        $this->post(route('printing.staff_directory.generate'), ['department_id' => 999999])->assertSessionHasErrors('department_id');
        $this->assertPdf($this->post(route('printing.staff_directory.generate').'?format=pdf', ['department_id' => $teaching->id]));
    }

    // ------------------------------------------------------------ permissions

    public function test_every_list_print_needs_the_printing_permission(): void
    {
        $cs = $this->classAndSection();
        $this->actingAsRole('student');

        foreach (['roster', 'attendance_sheet', 'class_routine', 'teacher_routine', 'due_notices', 'staff_directory'] as $name) {
            $this->get(route('printing.'.$name))->assertForbidden();
            $this->post(route('printing.'.$name.'.generate'), $cs + ['columns' => ['name'], 'month' => self::MONTH, 'mode' => 'blank', 'all' => 1, 'layout' => 1])->assertForbidden();
            $this->post(route('printing.'.$name.'.generate').'?format=pdf', $cs)->assertForbidden();
        }
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->get(route('printing.roster'))->assertRedirect();
    }
}
