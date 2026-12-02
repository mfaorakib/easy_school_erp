<?php

namespace Modules\Printing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Services\SeatPlanService;
use Modules\Timetable\Models\Classroom;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

/**
 * Every generated Printing document can be downloaded as a PDF (`?format=pdf`), and its print
 * page offers a Download PDF button next to Print. Bengali names must come out as Bengali text.
 */
class PrintPdfTest extends TestCase
{
    use RefreshDatabase;

    private const BENGALI_FIRST = 'রিফাত';

    private const BENGALI_LAST = 'আহমেদ';

    private array $placement;

    private Exam $exam;

    private Student $bengali;

    private Student $english;

    /** @var list<Classroom> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->placement = $this->classAndSection();
        $this->exam = Exam::create(['name' => 'Half Yearly', 'is_active' => true]);

        $subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        ExamSchedule::create($this->placement + [
            'exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'full_mark' => 100, 'pass_mark' => 33,
            'exam_date' => '2026-03-02', 'start_time' => '10:00', 'end_time' => '12:00',
        ]);

        $admit = app(StudentAdmissionService::class);
        $this->bengali = $admit->admit(['first_name' => self::BENGALI_FIRST, 'last_name' => self::BENGALI_LAST, 'roll_no' => 1] + $this->placement);
        $this->english = $admit->admit(['first_name' => 'Bilal', 'last_name' => 'Khan', 'roll_no' => 2] + $this->placement);

        // Two one-seat rooms, so the "all rooms" document has two pages.
        $this->rooms = [
            Classroom::create(['room_no' => 'R-1', 'capacity' => 1, 'is_active' => true]),
            Classroom::create(['room_no' => 'R-2', 'capacity' => 1, 'is_active' => true]),
        ];
        app(SeatPlanService::class)->generate($this->exam, array_map(fn ($r) => $r->id, $this->rooms), 1, false);
    }

    /** @return array<string, array{0:string, 1:string, 2:array}> name => [method, url, body] */
    private function documents(): array
    {
        $cs = ['class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id']];
        $sheet = $cs + ['all' => 1];

        return [
            'marksheet' => ['post', '/printing/marksheet', ['exam_id' => $this->exam->id] + $sheet],
            'tabulation' => ['post', '/printing/tabulation', ['exam_id' => $this->exam->id] + $cs],
            'progress card' => ['post', '/printing/progress-card', $sheet],
            'fee statement' => ['post', '/printing/invoice', $sheet],
            'exam routine' => ['post', '/printing/routine', ['exam_id' => $this->exam->id] + $cs],
            'seat plan, one room' => ['get', "/printing/seat-plan/{$this->exam->id}/room/{$this->rooms[0]->id}", []],
            'seat plan, all rooms' => ['get', "/printing/seat-plan/{$this->exam->id}/all", []],
        ];
    }

    private function hit(string $method, string $url, array $body, string $query = '')
    {
        return $method === 'post' ? $this->post($url.$query, $body) : $this->get($url.$query);
    }

    private function text(string $pdf): string
    {
        return (new Parser)->parseContent($pdf)->getText();
    }

    private function pages(string $pdf): int
    {
        return count((new Parser)->parseContent($pdf)->getPages());
    }

    public function test_every_document_returns_a_real_pdf(): void
    {
        foreach ($this->documents() as $name => [$method, $url, $body]) {
            $response = $this->hit($method, $url, $body, '?format=pdf');

            $this->assertSame(200, $response->getStatusCode(), $name);
            $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'), $name);
            $this->assertStringStartsWith('%PDF', $response->getContent(), $name);
        }
    }

    public function test_the_html_page_stays_the_default_and_offers_download_pdf_next_to_print(): void
    {
        foreach ($this->documents() as $name => [$method, $url, $body]) {
            $response = $this->hit($method, $url, $body)->assertOk();
            $html = $response->getContent();

            $this->assertStringContainsString('window.print()', $html, $name);
            $this->assertStringContainsString('Download PDF', $html, $name);
            $this->assertStringContainsString('btn-pdf', $html, $name);
            $this->assertStringNotContainsString('%PDF', substr($html, 0, 10), $name);

            if ($method === 'post') {
                // A page made by a POST downloads the file by posting the same selection again.
                $this->assertMatchesRegularExpression('#<form method="POST" action="[^"]*'.preg_quote($url, '#').'\?format=pdf"#', $html, $name);
                $this->assertStringContainsString('name="_token"', $html, $name);
                $this->assertStringContainsString('name="class_id"', $html, $name);
            } else {
                $this->assertStringContainsString('href="'.url($url).'?format=pdf"', $html, $name);
            }
        }
    }

    public function test_the_pdf_has_no_screen_toolbar_in_it(): void
    {
        foreach ($this->documents() as $name => [$method, $url, $body]) {
            $pdf = $this->hit($method, $url, $body, '?format=pdf')->getContent();

            $this->assertStringNotContainsString('Download PDF', $this->text($pdf), $name);
        }
    }

    public function test_the_tabulation_pdf_is_landscape_and_the_rest_are_portrait(): void
    {
        foreach ($this->documents() as $name => [$method, $url, $body]) {
            $pdf = $this->hit($method, $url, $body, '?format=pdf')->getContent();

            $this->assertSame(1, preg_match('#/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]#', $pdf, $m), $name);

            $landscape = (float) $m[1] > (float) $m[2];
            $this->assertSame($name === 'tabulation', $landscape, $name.' orientation');
        }
    }

    public function test_the_last_item_does_not_leave_a_blank_page(): void
    {
        $sheet = ['all' => 1, 'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id']];

        // Two students -> two sheets; two rooms -> two sheets.
        $this->assertSame(2, $this->pages($this->post('/printing/marksheet?format=pdf', ['exam_id' => $this->exam->id] + $sheet)->getContent()));
        $this->assertSame(2, $this->pages($this->post('/printing/progress-card?format=pdf', $sheet)->getContent()));
        $this->assertSame(2, $this->pages($this->post('/printing/invoice?format=pdf', $sheet)->getContent()));
        $this->assertSame(2, $this->pages($this->get("/printing/seat-plan/{$this->exam->id}/all?format=pdf")->getContent()));
        $this->assertSame(1, $this->pages($this->get("/printing/seat-plan/{$this->exam->id}/room/{$this->rooms[0]->id}?format=pdf")->getContent()));
    }

    public function test_bengali_names_come_out_as_bengali_text_in_the_pdf(): void
    {
        $cs = ['class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id']];

        $pdfs = [
            'marksheet' => $this->post('/printing/marksheet?format=pdf', ['exam_id' => $this->exam->id, 'holder_ids' => [$this->bengali->id]] + $cs)->getContent(),
            'progress card' => $this->post('/printing/progress-card?format=pdf', ['holder_ids' => [$this->bengali->id]] + $cs)->getContent(),
            'tabulation' => $this->post('/printing/tabulation?format=pdf', ['exam_id' => $this->exam->id] + $cs)->getContent(),
            'seat plan' => $this->get("/printing/seat-plan/{$this->exam->id}/all?format=pdf")->getContent(),
        ];

        foreach ($pdfs as $name => $pdf) {
            $text = $this->text($pdf);

            // Bengali drawn with real glyphs and a Unicode map: the extracted text holds the Bengali
            // letters, in drawn order (a pre-base vowel sign comes before its consonant, so the
            // surname reads "আহেমদ"). A font with no Bengali glyphs gives boxes - and no U+09xx.
            $this->assertTrue(str_contains($text, self::BENGALI_LAST) || str_contains($text, 'আহেমদ'), $name);
            $this->assertMatchesRegularExpression('/[\x{0980}-\x{09FF}]{4,}/u', $text, $name);
            $this->assertStringContainsString('FreeSerif', $pdf, $name.' uses a Bengali-capable font');
            $this->assertStringNotContainsString('????', $text, $name);
        }
    }

    public function test_bold_bengali_is_real_text_too_not_boxes(): void
    {
        // Table headings and names are bold; FreeSerif's own bold file has no Bengali glyphs, so
        // BanglaPdf thickens the regular face instead (a bold run used to be a row of boxes).
        $pdf = \App\Support\BanglaPdf::raw('<table><tr><th>শিক্ষার্থীর নাম</th><td><b>'.self::BENGALI_FIRST.'</b></td></tr></table>');

        $this->assertStringContainsString('নাম', $this->text($pdf));
        $this->assertStringContainsString('FreeSerif', $pdf);
        $this->assertStringNotContainsString('FreeSerifBold', $pdf);
    }
}
