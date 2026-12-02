<?php

namespace Modules\Printing\Tests\Feature;

use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\Guardian;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Services\SeatPlanService;
use Modules\Foundation\Services\SettingService;
use Modules\Printing\Services\AdmitCardService;
use Modules\Timetable\Models\Classroom;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

/**
 * Exam admit cards: pick an exam + class/section, tick students (or take the whole section),
 * print in the browser or download a PDF. One card per student with the class's exam routine
 * and, when a seat plan exists, the student's room and seat.
 */
class AdmitCardTest extends TestCase
{
    use RefreshDatabase;

    /** A real 1x1 PNG, so the photo test has an image file the renderers can actually read. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private array $placement;

    private Exam $exam;

    /** @var list<string> public-disk files this test wrote, removed in tearDown */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->placement = $this->classAndSection();
        $type = ExamType::create(['name' => 'Term', 'is_active' => true]);
        $this->exam = Exam::create(['name' => 'Half Yearly', 'exam_type_id' => $type->id, 'is_active' => true]);

        $settings = app(SettingService::class);
        $settings->set('school_name', 'Greenfield High School');
        $settings->set('address', '12 Learning Avenue, Dhaka');
        $settings->flush();
        School::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            Storage::disk('public')->delete($file);
        }
        School::flush();

        parent::tearDown();
    }

    private function admit(string $first, ?string $last = null, array $extra = []): Student
    {
        return app(StudentAdmissionService::class)->admit(
            ['first_name' => $first, 'last_name' => $last] + $extra + $this->placement
        );
    }

    private function paper(string $subject, string $date, array $extra = []): ExamSchedule
    {
        $sub = Subject::firstOrCreate(['name' => $subject], ['type' => 'theory', 'is_active' => true]);

        return ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $sub->id, 'full_mark' => 100, 'pass_mark' => 33,
            'exam_date' => $date, 'start_time' => '10:00', 'end_time' => '12:00',
        ] + $extra);
    }

    private function generate(array $body = [], string $query = '')
    {
        return $this->post('/printing/admit-card'.$query, $body + [
            'exam_id' => $this->exam->id, 'all' => 1,
            'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id'],
        ]);
    }

    private function room(string $no = 'R-101', int $capacity = 30): Classroom
    {
        return Classroom::create(['room_no' => $no, 'capacity' => $capacity, 'is_active' => true]);
    }

    private function putPhoto(string $name): string
    {
        $path = 'students/'.$name;
        Storage::disk('public')->put($path, base64_decode(self::PNG));
        $this->files[] = $path;

        return $path;
    }

    // ---------------------------------------------------------------- the picker

    public function test_the_picker_renders_paginated_with_a_whole_section_button(): void
    {
        foreach (range(1, 12) as $i) {
            $this->admit(sprintf('Pupil%02d', $i));
        }
        $this->paper('Maths', '2026-03-02');

        $pick = '?exam_id='.$this->exam->id.'&class_id='.$this->placement['class_id'].'&section_id='.$this->placement['section_id'];

        $this->get('/printing/admit-card')->assertOk()->assertSee('Admit Cards');
        $this->get('/printing/admit-card'.$pick.'&per_page=10&page=2')
            ->assertOk()
            ->assertViewHas('records', fn ($p) => $p->total() === 12 && $p->count() === 2 && $p->currentPage() === 2)
            ->assertSee('Print whole section')
            ->assertSee('Download PDF')
            ->assertSee('Papers scheduled for this class: 1.');
        $this->get('/printing/admit-card'.$pick.'&q=Pupil03')->assertOk()->assertSee('Pupil03')->assertDontSee('Pupil04');
    }

    public function test_the_picker_warns_when_the_class_has_no_schedule_and_when_there_is_no_seat_plan(): void
    {
        $this->admit('Nobody');
        $pick = '?exam_id='.$this->exam->id.'&class_id='.$this->placement['class_id'].'&section_id='.$this->placement['section_id'];

        $this->get('/printing/admit-card'.$pick)->assertOk()->assertSee('No exam schedule has been set for this class');

        $this->paper('Maths', '2026-03-02');
        $this->get('/printing/admit-card'.$pick)->assertOk()
            ->assertDontSee('No exam schedule has been set')
            ->assertSee('No seat plan has been generated for this exam yet');
    }

    // ---------------------------------------------------------------- the cards (HTML)

    public function test_a_section_prints_a_card_for_every_student_with_the_routine(): void
    {
        $aisha = $this->admit('Aisha', 'Rahman', ['roll_no' => 1, 'admission_no' => '7701']);
        $this->admit('Bilal', 'Khan', ['roll_no' => 2]);
        $this->paper('Maths', '2026-03-02');   // a Monday
        $this->paper('English', '2026-03-04', ['room' => 'Hall B']);

        $aisha->update(['guardian_id' => Guardian::create(['father_name' => 'Abdur Rahman', 'is_active' => true])->id]);

        $html = $this->generate()->assertOk()->getContent();

        foreach (['Greenfield High School', '12 Learning Avenue, Dhaka', 'Half Yearly', 'Term', 'Test Session',
            'Aisha Rahman', 'Bilal Khan', '7701', 'Abdur Rahman', 'Test Class / A',
            'Maths', 'English', '02 Mar 2026', '04 Mar 2026', 'Monday', 'Wednesday', '10:00 AM – 12:00 PM', 'Hall B',
            'Instructions', 'Class Teacher', 'Principal'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }

        $this->assertSame(2, substr_count($html, '<div class="ac">'));
        $this->assertSame(1, substr_count($html, 'class="ac-page'), 'two cards share one page');
        $this->assertStringContainsString('Download PDF', $html);
    }

    public function test_only_the_ticked_students_get_a_card(): void
    {
        $aisha = $this->admit('Aisha');
        $this->admit('Bilal');
        $this->paper('Maths', '2026-03-02');

        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'holder_ids' => [$aisha->id]])
            ->assertOk()->assertSee('Aisha')->assertDontSee('Bilal');

        // The page's own Download PDF button posts the same ticks again.
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'holder_ids' => [$aisha->id]])
            ->assertSee('name="holder_ids[0]" value="'.$aisha->id.'"', false)
            ->assertSee('/printing/admit-card?format=pdf', false);
    }

    public function test_two_cards_to_a_page_or_one_and_a_long_routine_gets_a_page_of_its_own(): void
    {
        foreach (['A', 'B', 'C'] as $n) {
            $this->admit("Pupil{$n}");
        }
        $this->paper('Maths', '2026-03-02');

        $pages = fn (string $html) => substr_count($html, 'class="ac-page');

        $this->assertSame(2, $pages($this->generate()->getContent()), '3 cards at 2 per page = 2 pages');
        $this->assertSame(3, $pages($this->generate(['per_sheet' => 1])->getContent()), '1 per page = 3 pages');
        $this->generate(['per_sheet' => 1])->assertSee('ac-page one', false);

        // A routine too long for half a page puts every card on its own page.
        foreach (range(1, AdmitCardService::MAX_ROWS_SHARED + 1) as $i) {
            $this->paper("Subject {$i}", '2026-03-'.str_pad((string) (($i % 20) + 1), 2, '0', STR_PAD_LEFT));
        }
        $this->assertSame(3, $pages($this->generate()->getContent()), 'long routine = one card per page');
    }

    public function test_a_long_bengali_name_is_shrunk_to_fit_and_not_cut(): void
    {
        $name = 'মোহাম্মদ আব্দুল্লাহ আল মামুন চৌধুরী সিদ্দিকী ইবনে';
        $this->admit($name);
        $this->paper('Maths', '2026-03-02');

        $this->generate()->assertOk()->assertSee($name)->assertSee('nm xlong', false);
    }

    // ---------------------------------------------------------------- guards

    public function test_an_exam_with_no_schedule_for_the_class_is_a_validation_message_not_a_blank_card(): void
    {
        $this->admit('Aisha');

        $response = $this->from('/printing/admit-card')->generate();

        $response->assertRedirect('/printing/admit-card')->assertSessionHasErrors('exam_id');
        $this->assertStringContainsString('No exam schedule has been set for Test Class / A', session('errors')->first('exam_id'));
        $this->assertStringContainsString('Half Yearly', session('errors')->first('exam_id'));

        // ... and no PDF either.
        $this->from('/printing/admit-card')->generate([], '?format=pdf')->assertRedirect('/printing/admit-card')->assertSessionHasErrors('exam_id');
    }

    public function test_the_form_is_validated(): void
    {
        $this->admit('Aisha');
        $this->paper('Maths', '2026-03-02');

        $this->post('/printing/admit-card', [])->assertSessionHasErrors(['exam_id', 'holder_ids']);
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id])->assertSessionHasErrors('holder_ids');
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'all' => 1])->assertSessionHasErrors(['class_id', 'section_id']);
        $this->post('/printing/admit-card', ['exam_id' => 9999, 'holder_ids' => [1]])->assertSessionHasErrors('exam_id');
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'holder_ids' => [1], 'per_sheet' => 5])->assertSessionHasErrors('per_sheet');
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'holder_ids' => range(1, 301)])->assertSessionHasErrors('holder_ids');

        // A section with nobody in it, and a tick that is not a student, both say so instead of printing nothing.
        $empty = \Modules\AcademicCore\Models\Section::create(['name' => 'Z', 'is_active' => true]);
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'all' => 1, 'class_id' => $this->placement['class_id'], 'section_id' => $empty->id])
            ->assertSessionHasErrors('holder_ids');
        $this->post('/printing/admit-card', ['exam_id' => $this->exam->id, 'holder_ids' => [987654]])->assertSessionHasErrors('holder_ids');
    }

    public function test_it_needs_the_printing_use_permission(): void
    {
        $this->admit('Aisha');
        $this->paper('Maths', '2026-03-02');

        $this->actingAsRole('teacher');

        $this->get('/printing/admit-card')->assertForbidden();
        $this->generate()->assertForbidden();
        $this->generate([], '?format=pdf')->assertForbidden();
    }

    // ---------------------------------------------------------------- photo / initial

    public function test_a_student_without_a_photo_gets_an_initial_avatar_and_one_with_a_photo_gets_the_picture(): void
    {
        $withPhoto = $this->admit('Pictured', null, ['photo' => $this->putPhoto('admit-test-pictured.png')]);
        $this->admit('নাজমা');           // multibyte first letter
        $this->admit('Brokenphoto', null, ['photo' => 'students/does-not-exist.png']);
        $this->paper('Maths', '2026-03-02');

        $html = $this->generate()->assertOk()->getContent();

        $this->assertStringContainsString('class="pimg" src="'.asset('storage/students/admit-test-pictured.png').'"', $html);
        $this->assertSame(1, substr_count($html, 'class="pimg"'), 'only the real photo is an <img>');
        $this->assertStringContainsString('<table class="av"><tr><td>ন</td>', $html);
        $this->assertStringContainsString('<table class="av"><tr><td>B</td>', $html, 'a missing photo file falls back to the initial, not a broken image');
        $this->assertNotNull($withPhoto);
    }

    // ---------------------------------------------------------------- seat

    public function test_the_seat_is_shown_when_a_seat_plan_exists_and_left_out_when_it_does_not(): void
    {
        $this->admit('Aisha');
        $this->paper('Maths', '2026-03-02');

        $this->generate()->assertOk()
            ->assertDontSee('Exam seat')->assertDontSee('Bench:');

        app(SeatPlanService::class)->generate($this->exam, [$this->room('R-101')->id], 2, false);

        $this->generate()->assertOk()
            ->assertSee('Exam seat')->assertSee('R-101')->assertSee('Bench: 1')->assertSee('Seat: 1');
    }

    public function test_a_student_left_out_of_the_seat_plan_prints_without_a_seat(): void
    {
        $this->admit('Seated');
        $this->paper('Maths', '2026-03-02');
        app(SeatPlanService::class)->generate($this->exam, [$this->room('R-101', 1)->id], 1, false);

        $this->admit('Latecomer');   // admitted after the plan was made: no assignment

        $html = $this->generate()->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, '<div class="ac">'));
        $this->assertSame(1, substr_count($html, 'Exam seat'), 'only the seated student has a seat row');
    }

    // ---------------------------------------------------------------- PDF

    public function test_the_pdf_is_a_real_pdf_without_the_screen_toolbar(): void
    {
        $this->admit('Aisha');
        $this->paper('Maths', '2026-03-02');

        $response = $this->generate([], '?format=pdf')->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $text = (new Parser)->parseContent($response->getContent())->getText();
        $this->assertStringContainsString('Greenfield High School', $text);
        $this->assertStringContainsString('Aisha', $text);
        $this->assertStringNotContainsString('Download PDF', $text);
    }

    public function test_a_bengali_name_is_in_the_pdf_as_text_not_boxes(): void
    {
        $this->admit('রিফাত', 'আহমেদ');
        $this->paper('Maths', '2026-03-02');

        $pdf = $this->generate([], '?format=pdf')->getContent();
        $text = (new Parser)->parseContent($pdf)->getText();

        // The extracted text carries the Bengali letters, in the order they are DRAWN: a pre-base
        // vowel sign such as the i-kar is drawn left of its consonant, so the name comes back
        // as "িরফাত আহেমদ". A font with no Bengali glyphs would give boxes - and no U+09xx at all.
        $this->assertMatchesRegularExpression('/[\x{0980}-\x{09FF}]{4,}/u', $text);
        $this->assertTrue(str_contains($text, 'আহমেদ') || str_contains($text, 'আহেমদ'), 'the surname is in the PDF text');
        $this->assertStringContainsString('FreeSerif', $pdf, 'drawn with a Bengali-capable font, not the default DejaVu (no Bengali glyphs)');
        $this->assertStringNotContainsString('????', $text);
    }

    public function test_the_photo_is_embedded_in_the_pdf_too(): void
    {
        $this->admit('Pictured', null, ['photo' => $this->putPhoto('admit-test-pdf.png')]);
        $this->paper('Maths', '2026-03-02');

        $pdf = $this->generate([], '?format=pdf')->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    public function test_one_card_per_page_pdf_is_produced_too(): void
    {
        $this->admit('Aisha');
        $this->paper('Maths', '2026-03-02');

        $this->assertStringStartsWith('%PDF', $this->generate(['per_sheet' => 1], '?format=pdf')->getContent());
    }

    // ---------------------------------------------------------------- queries

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_students(): void
    {
        $this->paper('Maths', '2026-03-02');
        $this->paper('English', '2026-03-04');
        $guardian = Guardian::create(['father_name' => 'Father', 'is_active' => true]);

        $make = function (int $n) use ($guardian) {
            return collect(range(1, $n))->map(function ($i) use ($guardian) {
                $student = $this->admit('Q'.uniqid().$i);
                $student->update(['guardian_id' => $guardian->id]);

                return $student->id;
            })->all();
        };

        $count = function (array $ids): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(AdmitCardService::class)->build(Exam::find($this->exam->id), $ids);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $few = $make(3);
        app(SeatPlanService::class)->generate($this->exam, [$this->room('R-1', 100)->id], 2, true);
        $small = $count($few);

        $many = array_merge($few, $make(20));
        $large = $count($many);

        $this->assertSame($small, $large, 'queries for 3 students vs 23 students');
        $this->assertLessThan(15, $large);
    }
}
